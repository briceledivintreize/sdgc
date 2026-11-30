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

/** Permissions d'un rôle système telles que définies dans le code (source de vérité). */
function declaredPermissions(SystemRole $role): array
{
    return collect($role->permissions())->map->value->sort()->values()->all();
}

it('installe les 9 rôles système avec exactement leurs permissions déclarées', function (): void {
    expect(Role::query()->where('is_system', true)->pluck('key')->sort()->values()->all())
        ->toBe(collect(SystemRole::cases())->map->value->sort()->values()->all());

    foreach (SystemRole::cases() as $role) {
        expect(systemRole($role)->permissionKeys())->toBe(declaredPermissions($role));
    }

    expect(systemRole(SystemRole::Owner)->permissionKeys())->toBe(collect(Permission::keys())->sort()->values()->all());
});

it('respecte les garanties essentielles de chaque rôle (§11.2)', function (): void {
    $has = fn (SystemRole $role, string $permission): bool => in_array($permission, declaredPermissions($role), true);

    // Le personnel de service ne gère ni l'équipe, ni les rôles, ni les taxes.
    foreach ([SystemRole::Waiter, SystemRole::Kitchen, SystemRole::Bar, SystemRole::Cashier] as $role) {
        expect($has($role, 'team.invite'))->toBeFalse()
            ->and($has($role, 'team.manage'))->toBeFalse()
            ->and($has($role, 'roles.manage'))->toBeFalse()
            ->and($has($role, 'taxes.manage'))->toBeFalse()
            ->and($has($role, 'catalog.manage'))->toBeFalse();
    }

    // L'auditeur ne modifie rien.
    expect(collect(declaredPermissions(SystemRole::Auditor))->every(fn (string $p): bool => str_ends_with($p, '.view')))->toBeTrue();

    // Seul le propriétaire détient une permission de portée organisation.
    expect($has(SystemRole::Manager, 'establishments.create'))->toBeFalse()
        ->and($has(SystemRole::Owner, 'establishments.create'))->toBeTrue();

    // La cuisine et le bar peuvent marquer un produit épuisé (§6.4).
    expect($has(SystemRole::Kitchen, 'products.toggle_availability'))->toBeTrue()
        ->and($has(SystemRole::Bar, 'products.toggle_availability'))->toBeTrue();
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

    $expected = collect([...declaredPermissions(SystemRole::Kitchen), ...declaredPermissions(SystemRole::Auditor)])
        ->unique()->sort()->values()->all();

    expect(app(Authorizer::class)->permissionsIn($user->id, $establishment->id))->toBe($expected)
        // Le cumul apporte à la fois audit.view (auditeur) et products.toggle_availability (cuisine).
        ->toContain('audit.view', 'products.toggle_availability');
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
