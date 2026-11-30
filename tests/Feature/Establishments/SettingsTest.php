<?php

declare(strict_types=1);

use App\Modules\Establishments\Data\EstablishmentSettings;
use App\Modules\IdentityAccess\Roles\SystemRole;

/*
| Paramètres d'établissement (cahier §19 : valeur par défaut raisonnable et validation métier).
*/

it('fournit des valeurs par défaut', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/settings'))
        ->assertOk()
        ->assertJsonPath('data.tables.allow_shared_sessions', false)
        ->assertJsonPath('data.tables.status_after_close', 'available');
});

it('modifie partiellement, valide strictement et journalise', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), ['tables' => ['status_after_close' => 'cleaning']])
        ->assertOk()
        ->assertJsonPath('data.tables.status_after_close', 'cleaning')
        ->assertJsonPath('data.tables.allow_shared_sessions', false);

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), [
        'tables' => ['status_after_close' => 'piscine', 'allow_shared_sessions' => 'oui'],
    ])->assertStatus(422)->assertJsonStructure(['errors' => ['tables.status_after_close', 'tables.allow_shared_sessions']]);

    expect(collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/audit-logs'))->json('data'))->pluck('action'))
        ->toContain('establishment.settings_updated');
});

it('exige floor.manage pour les paramètres de salle', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $waiter = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($establishment, '/settings'))->assertOk();
    $this->actingAs($waiter, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), ['tables' => ['allow_shared_sessions' => true]])
        ->assertStatus(403);
});

it('retombe sur les valeurs par défaut si le stockage contient des valeurs invalides', function (): void {
    $settings = EstablishmentSettings::fromArray(['tables' => ['allow_shared_sessions' => 'peut-être', 'status_after_close' => 'piscine']]);

    expect($settings->allowSharedTableSessions)->toBeFalse()
        ->and($settings->tableStatusAfterClose)->toBe('available');
});

it('règle la prise de commande : nom, téléphone, remarques et heure de bascule (§19, D4)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $floor = memberOf($establishment, SystemRole::FloorManager);

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/settings'))
        ->assertJsonPath('data.orders.require_customer_name', false)
        ->assertJsonPath('data.orders.require_customer_phone', false)
        ->assertJsonPath('data.orders.allow_notes', true)
        ->assertJsonPath('data.orders.business_day_cutoff', '05:00');

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), [
        'orders' => ['require_customer_name' => true, 'business_day_cutoff' => '04:30'],
    ])->assertOk()
        ->assertJsonPath('data.orders.require_customer_name', true)
        ->assertJsonPath('data.orders.allow_notes', true)
        ->assertJsonPath('data.orders.business_day_cutoff', '04:30');

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), [
        'orders' => ['business_day_cutoff' => '25:00', 'allow_notes' => 'oui'],
    ])->assertStatus(422)->assertJsonStructure(['errors' => ['orders.business_day_cutoff', 'orders.allow_notes']]);

    // establishment.update : le responsable de salle ne modifie pas ces règles.
    $this->actingAs($floor, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), ['orders' => ['allow_notes' => false]])
        ->assertStatus(403);
});
