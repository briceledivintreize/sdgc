<?php

declare(strict_types=1);

use App\Modules\Establishments\Models\Establishment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Tenancy\Models\Organization;

/*
| Établissements — règles R5 à R7.
*/

$payload = [
    'name' => 'Le Baobab',
    'type' => 'restaurant',
    'timezone' => 'Africa/Douala',
    'currency' => 'xaf',
    'locale' => 'fr',
    'phone' => '+237 6 99 00 00 01',
];

it('crée l’organisation au premier établissement et rend son auteur Propriétaire (R5)', function () use ($payload): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')->postJson(api('/establishments'), $payload)
        ->assertCreated()
        ->assertJsonPath('data.name', 'Le Baobab')
        ->assertJsonPath('data.currency', 'XAF')
        ->assertJsonPath('data.phone', '+237699000001')
        ->assertJsonPath('data.slug', 'le-baobab');

    $organization = Organization::query()->sole();
    expect($organization->owner_user_id)->toBe($user->id)
        ->and($response->json('data.organization_id'))->toBe($organization->id)
        ->and($response->json('data.my_permissions'))->toContain('team.invite', 'establishments.create');
});

it('crée les établissements suivants dans la même organisation', function () use ($payload): void {
    [$owner, $first] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->postJson(api('/establishments'), [...$payload, 'name' => 'Le Baobab Rooftop', 'type' => 'lounge'])
        ->assertCreated()
        ->assertJsonPath('data.organization_id', $first->organization_id);

    expect(Organization::query()->count())->toBe(1);
});

it('suspend les commandes d’un nouvel établissement (R7)', function () use ($payload): void {
    $this->actingAs(User::factory()->create(), 'sanctum')->postJson(api('/establishments'), $payload)
        ->assertJsonPath('data.order_acceptance_status', 'paused');
});

it('génère un slug unique sans le changer au renommage (R6)', function () use ($payload): void {
    [$owner, $establishment] = ownerWithEstablishment('Le Baobab');

    $other = $this->actingAs(User::factory()->create(), 'sanctum')->postJson(api('/establishments'), $payload)->json('data.slug');
    expect($other)->not->toBe($establishment->slug)->toStartWith('le-baobab-');

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment), ['name' => 'Chez Baobab'])
        ->assertOk()->assertJsonPath('data.slug', 'le-baobab');
});

it('valide la fiche : type, fuseau, devise prise en charge, langue', function () use ($payload): void {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->postJson(api('/establishments'), [...$payload, 'type' => 'piscine', 'timezone' => 'Mars/Olympus', 'currency' => 'ZZZ', 'locale' => 'de'])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['type', 'timezone', 'currency', 'locale']]);
});

it('liste uniquement les établissements accessibles', function (): void {
    [$ownerA, $a] = ownerWithEstablishment('Restaurant A');
    [, $b] = ownerWithEstablishment('Restaurant B');
    $waiterOfB = memberOf($b, SystemRole::Waiter);

    $this->actingAs($ownerA, 'sanctum')->getJson(api('/establishments'))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);

    $this->actingAs($waiterOfB, 'sanctum')->getJson(api('/establishments'))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $b->id);
});

it('modifie la fiche avec la permission et journalise l’avant / après', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $manager = memberOf($establishment, SystemRole::Manager);

    $this->actingAs($manager, 'sanctum')->patchJson(establishmentApi($establishment), ['address' => 'Bonapriso, Douala'])
        ->assertOk()->assertJsonPath('data.address', 'Bonapriso, Douala');

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/audit-logs'))
        ->assertOk()
        ->assertJsonPath('data.0.action', 'establishment.updated')
        ->assertJsonPath('data.0.before.address', null)
        ->assertJsonPath('data.0.after.address', 'Bonapriso, Douala')
        ->assertJsonPath('data.0.actor.id', $manager->id);
});

it('refuse la modification sans la permission (403), tout en autorisant la consultation', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $waiter = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($establishment))
        ->assertOk()
        ->assertJsonPath('data.my_permissions', collect(SystemRole::Waiter->permissions())->map->value->sort()->values()->all())
        ->assertJsonPath('data.my_permissions', fn (array $p): bool => ! in_array('establishment.update', $p, true));

    $this->actingAs($waiter, 'sanctum')->patchJson(establishmentApi($establishment), ['name' => 'Piraté'])
        ->assertStatus(403)->assertJsonPath('code', 'forbidden');

    expect(Establishment::query()->find($establishment->id)?->name)->toBe('Le Baobab');
});
