<?php

declare(strict_types=1);

use App\Modules\QrAccess\Http\Controllers\PublicQrController;
use App\Modules\QrAccess\Models\CustomerSession;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/*
| Parcours client par QR Code — cahier §4.1, §4.5 ; règles R36 à R43 ;
| scénarios 1 (table détectée), 2 (deux clients), 16 (table fermée), 17 (QR révoqué).
*/

function customerSessions(): Collection
{
    return app(TenantContext::class)->withoutScope(fn () => CustomerSession::query()->orderBy('created_at')->orderBy('id')->get());
}

it('affiche établissement, zone et table, sans rien créer (§4.1, R39 — scénario 1)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment('Le Baobab');
    [, $tableId] = areaAndTable($establishment, $owner, '08', 'Terrasse');
    [, $token] = qrFor($establishment, $owner, $tableId);

    $this->getJson(api("/public/qr/{$token}"))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.establishment.name', 'Le Baobab')
        ->assertJsonPath('data.area.name', 'Terrasse')
        ->assertJsonPath('data.table.name', '08')
        ->assertJsonPath('data.mode', 'production')
        // Honnêteté : les commandes de l'établissement sont suspendues (R7).
        ->assertJsonPath('data.ordering.available', false)
        ->assertJsonPath('data.ordering.reason', 'orders_paused')
        ->assertJsonMissingPath('data.table.id');

    expect(customerSessions())->toHaveCount(0);
});

it('répond 404 identique pour un jeton inconnu, mal formé ou révoqué (R36 — scénario 17)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [$qrId, $token] = qrFor($establishment, $owner, $tableId);
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/qr-codes/{$qrId}"))->assertNoContent();

    $revoked = $this->getJson(api("/public/qr/{$token}"))->assertNotFound()->json();
    $unknown = $this->getJson(api('/public/qr/'.str_repeat('x', 43)))->assertNotFound()->json();
    $this->getJson(api('/public/qr/court'))->assertNotFound()->assertJsonPath('code', 'qr_invalid');

    expect($revoked)->toBe($unknown)->and($revoked['code'])->toBe('qr_invalid');
    $this->postJson(api("/public/qr/{$token}/session"))->assertNotFound();
});

it('refuse l’accès par le QR d’une table hors service, avec un message clair (R37)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [, $token] = qrFor($establishment, $owner, $tableId);
    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/tables/{$tableId}/status"), ['status' => 'out_of_service'])->assertOk();

    $this->getJson(api("/public/qr/{$token}"))->assertStatus(409)->assertJsonPath('code', 'table_unavailable');
    $this->postJson(api("/public/qr/{$token}/session"))->assertStatus(409);
});

it('ouvre une session client dans un cookie httpOnly, sans session de table (R31, R40)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [, $token] = qrFor($establishment, $owner, $tableId);

    $response = $this->postJson(api("/public/qr/{$token}/session"))
        ->assertCreated()
        ->assertJsonPath('data.table.name', '08')
        ->assertJsonPath('data.session.resumed', false)
        ->assertCookie(PublicQrController::COOKIE, null, false);

    $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === PublicQrController::COOKIE);
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax');

    $session = customerSessions()->sole();
    expect($session->table_id)->toBe($tableId)
        ->and($session->table_session_id)->toBeNull()
        ->and($session->public_session_token_hash)->not->toBe($cookie->getValue());

    // Aucune session de table créée par un scan (R31).
    expect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/tables'))->json('data.0.status'))->toBe('available');
});

it('rattache la session client à la session de table ouverte (R40)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [, $token] = qrFor($establishment, $owner, $tableId);
    $tableSession = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->json('data.id');

    $this->postJson(api("/public/qr/{$token}/session"))->assertCreated();

    expect(customerSessions()->sole()->table_session_id)->toBe($tableSession);
});

it('donne deux sessions indépendantes à deux clients qui scannent le même QR (scénario 2)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [, $token] = qrFor($establishment, $owner, $tableId);

    $this->postJson(api("/public/qr/{$token}/session"))->assertCreated();
    $this->flushSession();
    $this->postJson(api("/public/qr/{$token}/session"))->assertCreated();

    expect(customerSessions())->toHaveCount(2)
        ->and(customerSessions()->pluck('public_session_token_hash')->unique())->toHaveCount(2);
});

it('reprend la session du même navigateur au rescannage (R41)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [, $token] = qrFor($establishment, $owner, $tableId);

    $first = $this->postJson(api("/public/qr/{$token}/session"))->assertCreated();
    $cookie = $first->getCookie(PublicQrController::COOKIE, false)->getValue();

    $this->withCredentials()->withUnencryptedCookie(PublicQrController::COOKIE, $cookie)
        ->postJson(api("/public/qr/{$token}/session"))
        ->assertOk()->assertJsonPath('data.session.resumed', true);

    expect(customerSessions())->toHaveCount(1);
});

it('expire les sessions client à la clôture de la table : le groupe suivant repart de zéro (R30 — scénario 16)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [, $token] = qrFor($establishment, $owner, $tableId);
    $tableSession = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/sessions"))->json('data.id');
    $cookie = $this->postJson(api("/public/qr/{$token}/session"))->getCookie(PublicQrController::COOKIE, false)->getValue();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, "/table-sessions/{$tableSession}/close"))->assertOk();

    $old = customerSessions()->sole();
    expect($old->status)->toBe('ended')->and($old->end_reason)->toBe('table_session_closed');

    // Le téléphone du groupe précédent rescanne : il obtient une NOUVELLE session.
    $this->withCredentials()->withUnencryptedCookie(PublicQrController::COOKIE, $cookie)
        ->postJson(api("/public/qr/{$token}/session"))->assertCreated()->assertJsonPath('data.session.resumed', false);
});

it('expire les sessions client à la révocation du QR, mais pas à sa régénération (R34, R35)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [$qrId, $token] = qrFor($establishment, $owner, $tableId);
    $this->postJson(api("/public/qr/{$token}/session"))->assertCreated();

    // Régénération : le client déjà installé continue.
    [$newQrId, $newToken] = qrFor($establishment, $owner, $tableId);
    expect(customerSessions()->first()->status)->toBe('active');

    // Révocation explicite : les sessions ouvertes avec ce QR s'arrêtent.
    $this->flushSession();
    $this->postJson(api("/public/qr/{$newToken}/session"))->assertCreated();
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/qr-codes/{$newQrId}"))->assertNoContent();

    $sessions = customerSessions();
    expect($sessions[0]->status)->toBe('active')
        ->and($sessions[1]->status)->toBe('ended')
        ->and($sessions[1]->end_reason)->toBe('qr_revoked');
});

it('signale clairement le mode test (R33)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [, $token] = qrFor($establishment, $owner, $tableId, 'test');

    $this->postJson(api("/public/qr/{$token}/session"))->assertCreated()->assertJsonPath('data.mode', 'test');
    expect(customerSessions()->sole()->is_test)->toBeTrue();
});

it('ne lit jamais un numéro de table envoyé par le navigateur (R43)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId, $t1] = areaAndTable($establishment, $owner, '01');
    $t2 = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tables'), ['area_id' => $areaId, 'display_name' => '02'])->json('data.id');
    [, $token] = qrFor($establishment, $owner, $t1);

    $this->postJson(api("/public/qr/{$token}/session"), ['table_id' => $t2, 'table' => '02'])
        ->assertCreated()->assertJsonPath('data.table.name', '01');
    expect(customerSessions()->sole()->table_id)->toBe($t1);
});

it('fait expirer une session client après la durée configurée (R42)', function (): void {
    config(['platform.customer_session_ttl_minutes' => 30]);
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [, $token] = qrFor($establishment, $owner, $tableId);
    $cookie = $this->postJson(api("/public/qr/{$token}/session"))->getCookie(PublicQrController::COOKIE, false)->getValue();

    $this->travel(31)->minutes();

    $this->withCredentials()->withUnencryptedCookie(PublicQrController::COOKIE, $cookie)
        ->postJson(api("/public/qr/{$token}/session"))->assertCreated()->assertJsonPath('data.session.resumed', false);
});
