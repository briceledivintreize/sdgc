<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\QrAccess\Models\TableQrToken;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;
use chillerlan\QRCode\QRCode;

/*
| Gestion des QR Codes — cahier §5.4 ; règles R32 à R35, R38.
*/

function storedQr(string $id): TableQrToken
{
    return app(TenantContext::class)->withoutScope(fn () => TableQrToken::query()->findOrFail($id));
}

it('génère un QR opaque : le jeton n’est stocké ni en clair, ni sous forme d’identifiant interne (R32)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [$qrId, $token] = qrFor($establishment, $owner, $tableId);

    $qr = storedQr($qrId);
    expect(SecretToken::isWellFormed($token))->toBeTrue()
        ->and($token)->not->toContain($tableId)->not->toContain($establishment->id)
        ->and($qr->public_token_hash)->toBe(SecretToken::hash($token))
        ->and($qr->token_encrypted)->not->toContain($token)
        ->and($qr->plainToken())->toBe($token)
        ->and($qr->token_version)->toBe(1);
});

it('produit une image SVG et PNG qui encode exactement l’adresse publique', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [$qrId, $token] = qrFor($establishment, $owner, $tableId);

    $png = $this->actingAs($owner, 'sanctum')->get(establishmentApi($establishment, "/qr-codes/{$qrId}/image?format=png"))
        ->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();

    expect((new QRCode)->readFromBlob((string) $png)->data)->toBe(rtrim((string) config('platform.qr_public_base_url'), '/').'/'.$token);

    $this->actingAs($owner, 'sanctum')->get(establishmentApi($establishment, "/qr-codes/{$qrId}/image?format=svg&download=1"))
        ->assertOk()->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Content-Disposition', 'attachment; filename="qr-08.svg"');
});

it('régénère : nouvelle version, ancien jeton révoqué, un seul actif par type (R33, R34)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [$first, $oldToken] = qrFor($establishment, $owner, $tableId);
    [$second, $newToken] = qrFor($establishment, $owner, $tableId);

    expect(storedQr($first)->status)->toBe('revoked')
        ->and(storedQr($second)->token_version)->toBe(2)
        ->and($newToken)->not->toBe($oldToken);

    $this->getJson(api("/public/qr/{$oldToken}"))->assertNotFound();
    $this->getJson(api("/public/qr/{$newToken}"))->assertOk();

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/qr-codes'))->assertJsonCount(1, 'data');
});

it('garde un QR de test distinct du QR de production (R33)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    qrFor($establishment, $owner, $tableId, 'production');
    [, $testToken] = qrFor($establishment, $owner, $tableId, 'test');

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/qr-codes'))->assertJsonCount(2, 'data');
    $this->getJson(api("/public/qr/{$testToken}"))->assertOk()->assertJsonPath('data.mode', 'test');
});

it('ne télécharge pas un QR révoqué', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    [$qrId] = qrFor($establishment, $owner, $tableId);
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/qr-codes/{$qrId}"))->assertNoContent();

    $this->actingAs($owner, 'sanctum')->get(establishmentApi($establishment, "/qr-codes/{$qrId}/image"))
        ->assertStatus(409)->assertJsonPath('code', 'qr_code_revoked');
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/qr-codes/{$qrId}"))
        ->assertStatus(409)->assertJsonPath('code', 'qr_code_already_revoked');
});

it('produit une planche PDF imprimable et marque les QR comme imprimés à la demande (§5.4)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId, $t1] = areaAndTable($establishment, $owner, '01');
    $t2 = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tables'), ['area_id' => $areaId, 'display_name' => '02'])->json('data.id');
    [$q1] = qrFor($establishment, $owner, $t1);
    [$q2] = qrFor($establishment, $owner, $t2);

    $pdf = $this->actingAs($owner, 'sanctum')->get(establishmentApi($establishment, '/qr-codes/sheet'))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect(substr((string) $pdf, 0, 5))->toBe('%PDF-');

    // Télécharger n'est pas imprimer : rien n'est marqué automatiquement.
    expect(storedQr($q1)->printed_at)->toBeNull();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/qr-codes/printed'), ['qr_code_ids' => [$q1, $q2]])
        ->assertOk()->assertJsonPath('data.marked', 2);
    expect(storedQr($q1)->printed_at)->not->toBeNull();
});

it('refuse une planche vide', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->get(establishmentApi($establishment, '/qr-codes/sheet'), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('code', 'no_qr_codes');
});

it('réserve la gestion des QR à qr.manage', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    $waiter = memberOf($establishment, SystemRole::Waiter);
    $floorManager = memberOf($establishment, SystemRole::FloorManager);

    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/qr-codes"))->assertStatus(403);
    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($establishment, '/qr-codes'))->assertStatus(403);
    $this->actingAs($floorManager, 'sanctum')->postJson(establishmentApi($establishment, "/tables/{$tableId}/qr-codes"))->assertCreated();
});

it('journalise génération, régénération et révocation', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $tableId] = areaAndTable($establishment, $owner);
    qrFor($establishment, $owner, $tableId);
    [$second] = qrFor($establishment, $owner, $tableId);
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/qr-codes/{$second}"))->assertNoContent();

    $actions = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/audit-logs'))->json('data'))->pluck('action');
    expect($actions)->toContain('qr.generated', 'qr.regenerated', 'qr.revoked');
});
