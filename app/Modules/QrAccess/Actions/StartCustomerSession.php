<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Actions;

use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\QrAccess\Models\CustomerSession;
use App\Modules\QrAccess\States\QrKind;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Ouvre (ou reprend) la session client d'un navigateur après un scan (R40 à R43).
 * Le jeton de session n'est renvoyé en clair qu'au moment de sa création, pour
 * être posé dans un cookie httpOnly ; seule son empreinte est stockée.
 */
final readonly class StartCustomerSession
{
    public function __construct(
        private ResolveQrToken $resolve,
        private TableSessions $tableSessions,
        private TenantContext $context,
    ) {}

    /** @return array{session: CustomerSession, token: string|null, resolved: array<string, mixed>} token null = session reprise */
    public function __invoke(string $plainQrToken, ?string $existingSessionToken): array
    {
        return DB::transaction(function () use ($plainQrToken, $existingSessionToken): array {
            $resolved = ($this->resolve)($plainQrToken, forUpdate: true);
            $qr = $resolved['qr'];

            return $this->context->withoutScope(function () use ($resolved, $qr, $existingSessionToken): array {
                $existing = $existingSessionToken !== null && SecretToken::isWellFormed($existingSessionToken)
                    ? CustomerSession::query()->where('public_session_token_hash', SecretToken::hash($existingSessionToken))->lockForUpdate()->first()
                    : null;

                // R41 : même navigateur, même table, session encore valide → on la reprend.
                if ($existing !== null && $existing->isUsable() && $existing->table_id === $qr->table_id && $existing->qr_token_id === $qr->id) {
                    $existing->forceFill(['last_seen_at' => now()])->save();

                    return ['session' => $existing, 'token' => null, 'resolved' => $resolved];
                }

                // Le navigateur change de table (ou de QR) : son ancienne session s'arrête.
                if ($existing !== null && $existing->status === 'active') {
                    $existing->forceFill(['status' => 'ended', 'ended_at' => now(), 'end_reason' => 'replaced'])->save();
                }

                $token = SecretToken::generate();
                // Identifiants de tenant posés explicitement à partir du jeton QR vérifié
                // (hors contexte tenant) : forceFill, jamais à partir de données du navigateur.
                $session = (new CustomerSession)->forceFill([
                    'organization_id' => $qr->organization_id,
                    'establishment_id' => $qr->establishment_id,
                    'table_id' => $qr->table_id,
                    'qr_token_id' => $qr->id,
                    'table_session_id' => $this->tableSessions->currentOpenSessionId($qr->table_id),
                    'public_session_token_hash' => $token->hash,
                    'is_test' => $qr->kind === QrKind::Test,
                    'status' => 'active',
                    'expires_at' => now()->addMinutes((int) config('platform.customer_session_ttl_minutes', 360)),
                    'last_seen_at' => now(),
                ]);
                $session->save();

                return ['session' => $session, 'token' => $token->plain, 'resolved' => $resolved];
            });
        });
    }
}
