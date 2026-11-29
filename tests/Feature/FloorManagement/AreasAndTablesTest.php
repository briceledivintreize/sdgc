<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;

/*
| Zones et tables — règles R20 à R26 (docs/06-salle-tables-qr.md).
*/

it('crée des zones et des tables, et les liste dans l’ordre', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId] = areaAndTable($establishment, $owner, '08');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tables'), [
        'area_id' => $areaId, 'display_name' => 'VIP 2', 'table_type' => 'private_room', 'capacity' => 12, 'notes' => 'Près de la scène',
    ])->assertCreated()->assertJsonPath('data.status', 'available')->assertJsonPath('data.table_type', 'private_room');

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/tables'))
        ->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.display_name', '08')
        ->assertJsonPath('data.1.display_name', 'VIP 2')
        ->assertJsonPath('data.0.open_sessions', []);
});

it('refuse deux zones ou deux tables du même nom, sans tenir compte de la casse (R20)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId] = areaAndTable($establishment, $owner, 'T1', 'Terrasse');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/areas'), ['name' => 'TERRASSE'])
        ->assertStatus(422)->assertJsonPath('code', 'area_name_taken');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tables'), ['area_id' => $areaId, 'display_name' => 't1'])
        ->assertStatus(422)->assertJsonPath('code', 'table_name_taken');
});

it('valide type et capacité (R21)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId] = areaAndTable($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tables'), [
        'area_id' => $areaId, 'display_name' => 'X', 'table_type' => 'piscine', 'capacity' => 0,
    ])->assertStatus(422)->assertJsonStructure(['errors' => ['table_type', 'capacity']]);
});

it('refuse une zone d’un autre établissement', function (): void {
    [$owner, $establishment] = ownerWithEstablishment('A');
    [$ownerB, $b] = ownerWithEstablishment('B');
    [$foreignArea] = areaAndTable($b, $ownerB);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tables'), ['area_id' => $foreignArea, 'display_name' => 'X'])
        ->assertStatus(422)->assertJsonPath('code', 'area_not_found');
});

it('ne supprime qu’une zone vide et une table sans historique (R22)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId, $tableId] = areaAndTable($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/areas/{$areaId}"))
        ->assertStatus(409)->assertJsonPath('code', 'area_not_empty');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->assertCreated();
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/tables/{$tableId}"))
        ->assertStatus(409)->assertJsonPath('code', 'table_has_history');
});

it('supprime une table neuve puis sa zone vide', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId, $tableId] = areaAndTable($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/tables/{$tableId}"))->assertNoContent();
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/areas/{$areaId}"))->assertNoContent();
});

it('refuse de supprimer une table dont un QR a été généré (historique protégé)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    qrFor($establishment, $owner, $tableId);

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/tables/{$tableId}"))
        ->assertStatus(409)->assertJsonPath('code', 'table_has_history');
});

it('applique les permissions : le serveur voit et opère, mais ne gère pas la salle (R26)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId, $tableId] = areaAndTable($establishment, $owner);
    $waiter = memberOf($establishment, SystemRole::Waiter);
    $kitchen = memberOf($establishment, SystemRole::Kitchen);

    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($establishment, '/tables'))->assertOk();
    $this->actingAs($waiter, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'cleaning'])->assertOk();
    $this->actingAs($waiter, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'out_of_service'])->assertStatus(403);
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($establishment, '/tables'), ['area_id' => $areaId, 'display_name' => 'Y'])->assertStatus(403);

    $this->actingAs($kitchen, 'sanctum')->getJson(establishmentApi($establishment, '/tables'))->assertStatus(403);
});

it('ne pose jamais « occupée » à la main et protège une table en service (R24, R25)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'occupied'])
        ->assertStatus(422)->assertJsonPath('code', 'status_set_by_session');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->assertCreated();
    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'available'])
        ->assertStatus(409)->assertJsonPath('code', 'table_has_open_session');
});

it('exige floor.manage pour sortir une table de l’état hors service', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $waiter = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'out_of_service'])->assertOk();
    $this->actingAs($waiter, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'available'])->assertStatus(403);
});

it('journalise la création et le changement de statut', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'reserved'])->assertOk();

    $actions = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/audit-logs'))->json('data'))->pluck('action');
    expect($actions)->toContain('area.created', 'table.created', 'table.status_changed');
});
