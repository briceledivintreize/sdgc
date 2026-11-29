<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;

/*
| Sessions de table — règles R27 à R30 (cahier §5.3 ; scénario 16).
*/

it('ouvre une session : la table devient occupée, avec convives et serveur responsable', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $waiter = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"), [
        'guest_count' => 4, 'responsible_user_id' => $waiter->id,
    ])->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.guest_count', 4);

    $table = $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/tables'))->json('data.0');
    expect($table['status'])->toBe('occupied')
        ->and($table['open_sessions'][0]['responsible']['id'])->toBe($waiter->id);
});

it('refuse un responsable qui n’est pas un serveur actif de l’établissement', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $kitchen = memberOf($establishment, SystemRole::Kitchen);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"), ['responsible_user_id' => $kitchen->id])
        ->assertStatus(422)->assertJsonPath('code', 'responsible_not_eligible');
});

it('empêche deux sessions ouvertes sur la même table (R28)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->assertCreated();
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))
        ->assertStatus(409)->assertJsonPath('code', 'table_session_already_open');
});

it('autorise le partage de table si l’établissement l’active, et ne libère qu’à la dernière clôture (R28, R29)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), ['tables' => ['allow_shared_sessions' => true]])->assertOk();

    $first = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->assertCreated()->json('data.id');
    $second = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->assertCreated()->json('data.id');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/table-sessions/{$first}/close"))->assertOk();
    expect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/tables'))->json('data.0.status'))->toBe('occupied');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/table-sessions/{$second}/close"))->assertOk();
    expect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/tables'))->json('data.0.status'))->toBe('available');
});

it('refuse d’ouvrir une session sur une table hors service (R27)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'out_of_service'])->assertOk();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))
        ->assertStatus(409)->assertJsonPath('code', 'table_out_of_service');
});

it('clôture explicitement, applique le statut configuré, puis permet une nouvelle session (R29, scénario 16)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), ['tables' => ['status_after_close' => 'cleaning']])->assertOk();

    $session = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->json('data.id');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/table-sessions/{$session}/close"))
        ->assertOk()->assertJsonPath('data.status', 'closed');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/table-sessions/{$session}/close"))
        ->assertStatus(409)->assertJsonPath('code', 'table_session_not_open');

    expect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/tables'))->json('data.0.status'))->toBe('cleaning');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->assertCreated();
});

it('refuse de clôturer la session d’un autre établissement', function (): void {
    [$ownerA, $a] = ownerWithEstablishment('A');
    [$ownerB, $b] = ownerWithEstablishment('B');
    [, $tableB] = areaAndTable($b, $ownerB);
    $sessionB = $this->actingAs($ownerB, 'sanctum')->postJson(establishmentApi($b, "/tables/{$tableB}/sessions"))->json('data.id');

    $this->actingAs($ownerA, 'sanctum')->postJson(establishmentApi($a, "/table-sessions/{$sessionB}/close"))
        ->assertNotFound()->assertJsonPath('code', 'table_session_not_found');
});

it('exige tables.operate', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $bar = memberOf($establishment, SystemRole::Bar);

    $this->actingAs($bar, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->assertStatus(403);
});
