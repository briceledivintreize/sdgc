<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use Illuminate\Support\Facades\Route;

/*
| Scénario 11 du cahier : « un employé d'un établissement tente d'accéder aux
| commandes d'un autre : accès refusé ».
|
| Pour CHAQUE route d'établissement, le propriétaire et le gérant de A reçoivent
| 404 sur l'établissement B (jamais 403 : on ne révèle pas son existence).
| Un test garantit en plus qu'aucune route d'établissement n'échappe à cette liste.
*/

it('couvre toutes les routes d’établissement déclarées', function (): void {
    $declared = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/v1/establishments/{establishment}'))
        ->flatMap(fn ($route): array => collect($route->methods())->reject(fn ($m): bool => $m === 'HEAD')
            ->map(fn ($m): string => $m.' '.preg_replace('/\{[^}]+\}/', '*', substr($route->uri(), strlen('api/v1/establishments/{establishment}'))))
            ->all())
        ->sort()->values()->all();

    $tested = collect(establishmentRoutes())
        ->map(fn (array $r): string => $r[0].' '.preg_replace(['/[0-9a-f-]{36}/', '#^/exports/[a-z]+$#'], ['*', '/exports/*'], $r[1]))
        ->sort()->values()->all();

    expect($tested)->toBe($declared);
});

it('refuse au propriétaire de A l’établissement B, sur chaque route', function (string $method, string $path): void {
    [$ownerA] = ownerWithEstablishment('A');
    [, $b] = ownerWithEstablishment('B');

    $this->actingAs($ownerA, 'sanctum')
        ->json($method, establishmentApi($b, $path), ['name' => 'x', 'identifier' => 'x@example.com', 'role_id' => $b->id, 'permissions' => []])
        ->assertNotFound();
})->with(establishmentRoutes());

it('refuse au gérant de A l’établissement B, sur chaque route', function (string $method, string $path): void {
    [, $a] = ownerWithEstablishment('A');
    [, $b] = ownerWithEstablishment('B');
    $managerA = memberOf($a, SystemRole::Manager);

    $this->actingAs($managerA, 'sanctum')->json($method, establishmentApi($b, $path))->assertNotFound();
})->with(establishmentRoutes());

it('répond 404 identique pour un établissement inexistant ou un identifiant invalide', function (): void {
    [$owner] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->getJson(api('/establishments/01900000-0000-7000-8000-000000000000'))->assertNotFound();
    $this->actingAs($owner, 'sanctum')->getJson(api('/establishments/pas-un-uuid'))->assertNotFound();
});

it('refuse les objets de B adressés à travers l’établissement A (zones, tables, QR)', function (): void {
    [$ownerA, $a] = ownerWithEstablishment('A');
    [$ownerB, $b] = ownerWithEstablishment('B');
    [$areaB, $tableB] = areaAndTable($b, $ownerB);
    [$qrB] = qrFor($b, $ownerB, $tableB);

    $as = $this->actingAs($ownerA, 'sanctum');
    $as->patchJson(establishmentApi($a, "/areas/{$areaB}"), ['name' => 'Piratée'])->assertNotFound();
    $as->patchJson(establishmentApi($a, "/tables/{$tableB}"), ['display_name' => 'Piratée'])->assertNotFound();
    $as->putJson(establishmentApi($a, "/tables/{$tableB}/status"), ['status' => 'cleaning'])->assertNotFound();
    $as->postJson(establishmentApi($a, "/tables/{$tableB}/sessions"))->assertNotFound();
    $as->postJson(establishmentApi($a, "/tables/{$tableB}/qr-codes"))->assertNotFound();
    $as->get(establishmentApi($a, "/qr-codes/{$qrB}/image"))->assertNotFound();
    $as->deleteJson(establishmentApi($a, "/qr-codes/{$qrB}"))->assertNotFound();
    $as->postJson(establishmentApi($a, '/qr-codes/printed'), ['qr_code_ids' => [$qrB]])->assertOk()->assertJsonPath('data.marked', 0);
    $as->get(establishmentApi($a, '/qr-codes/sheet?table_ids[]='.$tableB), ['Accept' => 'application/json'])->assertStatus(422);
});

it('refuse les objets du catalogue de B adressés à travers l’établissement A', function (): void {
    [$ownerA, $a] = ownerWithEstablishment('A');
    [$ownerB, $b] = ownerWithEstablishment('B');
    [$stationB, $categoryB] = catalogBasics($b, $ownerB);
    $productB = $this->actingAs($ownerB, 'sanctum')->postJson(establishmentApi($b, '/products'), productPayload($categoryB))->json('data.id');
    $taxB = $this->actingAs($ownerB, 'sanctum')->postJson(establishmentApi($b, '/tax-rules'), ['name' => 'TVA', 'rate' => '18'])->json('data.id');

    $as = $this->actingAs($ownerA, 'sanctum');
    $as->getJson(establishmentApi($a, "/products/{$productB}"))->assertNotFound();
    $as->patchJson(establishmentApi($a, "/products/{$productB}"), ['base_price' => '1'])->assertNotFound();
    $as->putJson(establishmentApi($a, "/products/{$productB}/availability"), ['status' => 'sold_out'])->assertNotFound();
    $as->deleteJson(establishmentApi($a, "/products/{$productB}"))->assertNotFound();
    $as->patchJson(establishmentApi($a, "/categories/{$categoryB}"), ['status' => 'hidden'])->assertNotFound();
    $as->patchJson(establishmentApi($a, "/preparation-stations/{$stationB}"), ['name' => 'Piraté'])->assertNotFound();
    $as->patchJson(establishmentApi($a, "/tax-rules/{$taxB}"), ['rate' => '0'])->assertNotFound();
    $as->getJson(establishmentApi($a, '/products'))->assertJsonCount(0, 'data');
});

it('ne laisse fuiter aucune donnée de B dans les listes de A', function (): void {
    [$ownerA, $a] = ownerWithEstablishment('A');
    [$ownerB, $b] = ownerWithEstablishment('B');
    memberOf($b, SystemRole::Waiter);
    $this->actingAs($ownerB, 'sanctum')->postJson(establishmentApi($b, '/invitations'), [
        'identifier' => 'secret-b@example.com', 'role_id' => systemRole(SystemRole::Waiter)->id,
    ])->assertCreated();

    $members = $this->actingAs($ownerA, 'sanctum')->getJson(establishmentApi($a, '/members'))->json('data');
    $invitations = $this->actingAs($ownerA, 'sanctum')->getJson(establishmentApi($a, '/invitations'))->json('data');
    $audit = $this->actingAs($ownerA, 'sanctum')->getJson(establishmentApi($a, '/audit-logs'))->json('data');

    expect($members)->toHaveCount(1)
        ->and($invitations)->toBe([])
        ->and(collect($audit)->pluck('action')->all())->toBe(['establishment.created']);
});
