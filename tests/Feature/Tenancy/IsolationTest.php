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

/** @return list<array{0: string, 1: string}> méthode, chemin relatif à l'établissement */
function establishmentRoutes(): array
{
    $uuid = '01900000-0000-7000-8000-000000000000';

    return [
        ['GET', ''],
        ['PATCH', ''],
        ['GET', '/members'],
        ['PUT', "/members/{$uuid}/roles"],
        ['PUT', "/members/{$uuid}/status"],
        ['GET', '/roles'],
        ['POST', '/roles'],
        ['PUT', "/roles/{$uuid}"],
        ['DELETE', "/roles/{$uuid}"],
        ['GET', '/invitations'],
        ['POST', '/invitations'],
        ['DELETE', "/invitations/{$uuid}"],
        ['GET', '/audit-logs'],
        ['GET', '/settings'],
        ['PATCH', '/settings'],
        ['PUT', '/order-acceptance'],
        // Phase 2 — salle et QR Codes
        ['GET', '/areas'],
        ['POST', '/areas'],
        ['PATCH', "/areas/{$uuid}"],
        ['DELETE', "/areas/{$uuid}"],
        ['GET', '/tables'],
        ['POST', '/tables'],
        ['PATCH', "/tables/{$uuid}"],
        ['DELETE', "/tables/{$uuid}"],
        ['PUT', "/tables/{$uuid}/status"],
        ['POST', "/tables/{$uuid}/sessions"],
        ['POST', "/table-sessions/{$uuid}/close"],
        ['GET', '/qr-codes'],
        ['GET', '/qr-codes/sheet'],
        ['POST', '/qr-codes/printed'],
        ['POST', "/tables/{$uuid}/qr-codes"],
        ['GET', "/qr-codes/{$uuid}/image"],
        ['DELETE', "/qr-codes/{$uuid}"],
        // Phase 3 — catalogue
        ['GET', '/preparation-stations'],
        ['POST', '/preparation-stations'],
        ['PATCH', "/preparation-stations/{$uuid}"],
        ['DELETE', "/preparation-stations/{$uuid}"],
        ['GET', '/tax-rules'],
        ['POST', '/tax-rules'],
        ['PATCH', "/tax-rules/{$uuid}"],
        ['DELETE', "/tax-rules/{$uuid}"],
        ['GET', '/categories'],
        ['POST', '/categories'],
        ['PATCH', "/categories/{$uuid}"],
        ['DELETE', "/categories/{$uuid}"],
        ['POST', "/categories/{$uuid}/image"],
        ['DELETE', "/categories/{$uuid}/image"],
        ['GET', '/products'],
        ['POST', '/products'],
        ['GET', "/products/{$uuid}"],
        ['PATCH', "/products/{$uuid}"],
        ['DELETE', "/products/{$uuid}"],
        ['PUT', "/products/{$uuid}/availability"],
        ['PUT', "/products/{$uuid}/options/{$uuid}/availability"],
        ['POST', "/products/{$uuid}/image"],
        ['DELETE', "/products/{$uuid}/image"],
        // Phase 4 — commandes
        ['GET', '/orders'],
        ['GET', "/orders/{$uuid}"],
        // Phase 5 — tableau des commandes, décisions, postes de préparation
        ['GET', '/orders/board'],
        ['POST', "/orders/{$uuid}/accept"],
        ['POST', "/orders/{$uuid}/reject"],
        ['POST', "/orders/{$uuid}/hold"],
        ['POST', "/orders/{$uuid}/resume"],
        ['POST', "/orders/{$uuid}/cancel"],
        ['PUT', "/orders/{$uuid}/priority"],
        ['GET', '/kds/stations'],
        ['PUT', "/kds/stations/{$uuid}/members"],
        ['GET', "/kds/stations/{$uuid}/tickets"],
        ['POST', "/kds/tickets/{$uuid}/start"],
        ['POST', "/kds/tickets/{$uuid}/ready"],
        ['POST', "/kds/tickets/{$uuid}/items/{$uuid}/ready"],
        // Phase 6 — salle et livraison, demandes des clients, notifications
        ['GET', '/service/orders'],
        ['POST', "/orders/{$uuid}/assign"],
        ['POST', "/orders/{$uuid}/pick-up"],
        ['POST', "/orders/{$uuid}/deliver"],
        ['POST', "/orders/{$uuid}/issues"],
        ['POST', "/order-issues/{$uuid}/resolve"],
        ['GET', '/floor/overview'],
        ['GET', '/service-requests'],
        ['POST', "/service-requests/{$uuid}/acknowledge"],
        ['POST', "/service-requests/{$uuid}/resolve"],
        ['GET', '/notifications'],
        ['POST', '/notifications/read-all'],
        ['POST', "/notifications/{$uuid}/read"],
        // Phase 7 — finance
        ['GET', '/invoices'],
        ['POST', '/invoices'],
        ['GET', "/invoices/{$uuid}"],
        ['POST', "/invoices/{$uuid}/settle"],
        ['POST', "/invoices/{$uuid}/void"],
        ['POST', "/invoices/{$uuid}/payments"],
        ['POST', "/payments/{$uuid}/void"],
        ['POST', "/payments/{$uuid}/refunds"],
        ['GET', '/cash/current'],
        ['GET', '/cash/sessions'],
        ['POST', '/cash/sessions'],
        ['GET', "/cash/sessions/{$uuid}"],
        ['POST', "/cash/sessions/{$uuid}/close"],
        ['POST', '/cash/movements'],
        ['GET', '/reports/summary'],
        ['GET', '/dashboard'],
        // Phase 9 — échanges, stocks, performance, exports
        ['GET', '/conversations'],
        ['GET', "/conversations/{$uuid}"],
        ['POST', "/conversations/{$uuid}/messages"],
        ['POST', "/conversations/{$uuid}/close"],
        ['POST', "/conversations/{$uuid}/reopen"],
        ['GET', '/stock-items'],
        ['POST', '/stock-items'],
        ['PATCH', "/stock-items/{$uuid}"],
        ['GET', "/stock-items/{$uuid}/movements"],
        ['POST', "/stock-items/{$uuid}/movements"],
        ['POST', '/stock-counts'],
        ['GET', '/reports/performance'],
        ['GET', '/exports/sales'],
    ];
}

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
