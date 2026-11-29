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
