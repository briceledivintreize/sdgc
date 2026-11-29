<?php

declare(strict_types=1);

use App\Modules\Establishments\Models\Establishment;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Roles\PermissionSynchronizer;
use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\MemberStatus;
use Illuminate\Support\Facades\DB;

/*
| Rôles et permissions (cahier §11.2 ; docs/05-roles-permissions.md §1 à §3).
*/

it('installe les 9 rôles système avec leurs permissions', function (): void {
    expect(Role::query()->where('is_system', true)->pluck('key')->sort()->values()->all())
        ->toBe(collect(SystemRole::cases())->map->value->sort()->values()->all());

    expect(systemRole(SystemRole::Owner)->permissionKeys())->toBe(collect(Permission::keys())->sort()->values()->all())
        ->and(systemRole(SystemRole::Waiter)->permissionKeys())->toBe(['establishment.view', 'floor.view', 'tables.operate'])
        ->and(systemRole(SystemRole::Kitchen)->permissionKeys())->toBe(['establishment.view'])
        ->and(systemRole(SystemRole::Auditor)->permissionKeys())->toBe(['audit.view', 'establishment.view', 'floor.view', 'team.view']);
});

it('synchronise de façon idempotente', function (): void {
    $before = DB::table('role_permissions')->count();

    app(PermissionSynchronizer::class)->sync();
    app(PermissionSynchronizer::class)->sync();

    expect(DB::table('role_permissions')->count())->toBe($before)
        ->and(Role::query()->where('is_system', true)->count())->toBe(count(SystemRole::cases()));
});

it('cumule les permissions de plusieurs rôles dans un établissement (§11.2)', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $user = memberOf($establishment, SystemRole::Kitchen, SystemRole::Auditor);

    expect(app(Authorizer::class)->permissionsIn($user->id, $establishment->id))
        ->toBe(['audit.view', 'establishment.view', 'floor.view', 'team.view']);
});

it('ne donne aucun droit dans un autre établissement de la même organisation (§11.2)', function (): void {
    [$owner, $first] = ownerWithEstablishment('Premier');
    $this->actingAs($owner, 'sanctum')->postJson(api('/establishments'), [
        'name' => 'Second', 'type' => 'bar', 'timezone' => 'Africa/Douala', 'currency' => 'XAF', 'locale' => 'fr',
    ])->assertCreated();
    $second = Establishment::query()->where('name', 'Second')->sole();

    $manager = memberOf($first, SystemRole::Manager);
    $authorizer = app(Authorizer::class);

    expect($authorizer->hasAccess($manager->id, $first->id))->toBeTrue()
        ->and($authorizer->hasAccess($manager->id, $second->id))->toBeFalse()
        ->and($authorizer->permissionsIn($manager->id, $second->id))->toBe([]);

    // Le propriétaire, lui, a une portée organisation : il accède aux deux.
    expect($authorizer->hasAccess($owner->id, $second->id))->toBeTrue();
});

it('retire tout accès à un membre désactivé', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $user = memberOf($establishment, SystemRole::Manager);

    app(Memberships::class)->setEstablishmentMemberStatus($establishment->id, $user->id, MemberStatus::Disabled);

    $this->actingAs($user, 'sanctum')->getJson(establishmentApi($establishment))->assertNotFound();
});
