<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;

/*
| Gestion de l'équipe — règles R8, R10.
*/

it('liste les membres avec leurs rôles, propriétaire compris', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $waiter = memberOf($establishment, SystemRole::Waiter, SystemRole::Bar);

    $members = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/members'))->assertOk()->json('data'));

    expect($members)->toHaveCount(2)
        ->and($members->firstWhere('user_id', $owner->id)['is_owner'])->toBeTrue()
        ->and(collect($members->firstWhere('user_id', $waiter->id)['roles'])->pluck('key')->sort()->values()->all())->toBe(['bar', 'waiter']);
});

it('modifie les rôles d’un membre et journalise le changement', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $member = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/members/{$member->id}/roles"), [
        'role_ids' => [systemRole(SystemRole::FloorManager)->id, systemRole(SystemRole::Cashier)->id],
    ])->assertNoContent();

    $this->actingAs($member, 'sanctum')->getJson(establishmentApi($establishment))
        ->assertJsonPath('data.my_permissions', collect([...SystemRole::FloorManager->permissions(), ...SystemRole::Cashier->permissions()])
            ->map->value->unique()->sort()->values()->all());

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/audit-logs'))
        ->assertJsonPath('data.0.action', 'member.roles_changed')
        ->assertJsonPath('data.0.before.roles', ['waiter'])
        ->assertJsonPath('data.0.after.roles', ['cashier', 'floor_manager']);
});

it('interdit de modifier ses propres rôles ou de se désactiver (R10)', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $manager = memberOf($establishment, SystemRole::Manager);

    $this->actingAs($manager, 'sanctum')->putJson(establishmentApi($establishment, "/members/{$manager->id}/roles"), [
        'role_ids' => [systemRole(SystemRole::Waiter)->id],
    ])->assertStatus(403)->assertJsonPath('code', 'cannot_manage_self');

    $this->actingAs($manager, 'sanctum')->putJson(establishmentApi($establishment, "/members/{$manager->id}/status"), ['status' => 'disabled'])
        ->assertStatus(403)->assertJsonPath('code', 'cannot_manage_self');
});

it('interdit de toucher au propriétaire de l’organisation (R10)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $manager = memberOf($establishment, SystemRole::Manager);

    $this->actingAs($manager, 'sanctum')->putJson(establishmentApi($establishment, "/members/{$owner->id}/status"), ['status' => 'disabled'])
        ->assertStatus(404); // le propriétaire n'est pas membre d'établissement : rien à désactiver ici
});

it('désactive un membre, qui perd immédiatement l’accès, puis le réactive', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $waiter = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/members/{$waiter->id}/status"), ['status' => 'disabled'])
        ->assertNoContent();
    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($establishment))->assertNotFound();

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/members/{$waiter->id}/status"), ['status' => 'active'])
        ->assertNoContent();
    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($establishment))->assertOk();
});

it('exige team.manage pour modifier un membre', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $floorManager = memberOf($establishment, SystemRole::FloorManager);
    $waiter = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($floorManager, 'sanctum')->putJson(establishmentApi($establishment, "/members/{$waiter->id}/status"), ['status' => 'disabled'])
        ->assertStatus(403);
});

it('refuse un rôle personnalisé d’un autre établissement', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$otherOwner, $other] = ownerWithEstablishment('Ailleurs');
    $foreignRole = $this->actingAs($otherOwner, 'sanctum')
        ->postJson(establishmentApi($other, '/roles'), ['name' => 'Plongeur', 'permissions' => ['establishment.view']])
        ->json('data.id');
    $member = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/members/{$member->id}/roles"), ['role_ids' => [$foreignRole]])
        ->assertStatus(422)->assertJsonPath('code', 'role_not_assignable');
});
