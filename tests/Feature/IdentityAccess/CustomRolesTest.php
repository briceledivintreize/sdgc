<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\IdentityAccess\Roles\SystemRole;

/*
| Rôles personnalisés — règle R11.
*/

it('crée, modifie et supprime un rôle personnalisé', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/roles'), [
        'name' => 'Chef de rang', 'permissions' => ['establishment.view', 'team.view'],
    ])->assertCreated()->assertJsonPath('data.key', 'chef_de_rang')->json('data.id');

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/roles/{$id}"), [
        'name' => 'Chef de rang', 'permissions' => ['establishment.view'],
    ])->assertOk();

    $roles = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/roles'))->json('data'));
    expect($roles->firstWhere('id', $id)['permissions'])->toBe(['establishment.view'])
        ->and($roles->where('is_system', true)->pluck('key'))->not->toContain('owner');

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/roles/{$id}"))->assertNoContent();
});

it('refuse un rôle personnalisé contenant des droits que l’auteur n’a pas', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $limited = memberOf($establishment, SystemRole::Waiter);
    $role = Role::query()->create([
        'organization_id' => $establishment->organization_id, 'establishment_id' => $establishment->id,
        'key' => 'gestion_roles', 'name' => 'Gestion des rôles', 'scope' => 'establishment', 'is_system' => false,
    ]);
    $role->syncPermissions(['establishment.view', 'roles.manage']);
    UserRole::query()->create([
        'user_id' => $limited->id, 'role_id' => $role->id,
        'organization_id' => $establishment->organization_id, 'establishment_id' => $establishment->id,
    ]);

    $this->actingAs($limited, 'sanctum')->postJson(establishmentApi($establishment, '/roles'), [
        'name' => 'Super', 'permissions' => ['team.manage'],
    ])->assertStatus(403)->assertJsonPath('code', 'role_exceeds_your_permissions')
        ->assertJsonPath('context.missing_permissions', ['team.manage']);
});

it('refuse une permission de portée organisation dans un rôle personnalisé', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/roles'), [
        'name' => 'Expansion', 'permissions' => ['establishments.create'],
    ])->assertStatus(422)->assertJsonStructure(['errors' => ['permissions.0']]);
});

it('protège les rôles système', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $manager = systemRole(SystemRole::Manager);

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/roles/{$manager->id}"), [
        'name' => 'Gérant', 'permissions' => [],
    ])->assertStatus(403)->assertJsonPath('code', 'system_role_immutable');

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/roles/{$manager->id}"))
        ->assertStatus(403);
});

it('refuse de supprimer un rôle encore attribué', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/roles'), [
        'name' => 'Plongeur', 'permissions' => ['establishment.view'],
    ])->json('data.id');
    memberOf($establishment, Role::query()->findOrFail($id));

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/roles/{$id}"))
        ->assertStatus(409)->assertJsonPath('code', 'role_in_use');
});

it('refuse deux rôles du même nom dans l’établissement, y compris face à un rôle système', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/roles'), [
        'name' => 'Waiter', 'permissions' => [],
    ])->assertStatus(422)->assertJsonPath('code', 'role_name_taken');
});
