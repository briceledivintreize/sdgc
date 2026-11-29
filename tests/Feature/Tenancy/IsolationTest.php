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
        ->map(fn (array $r): string => $r[0].' '.preg_replace('/[0-9a-f-]{36}/', '*', $r[1]))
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
