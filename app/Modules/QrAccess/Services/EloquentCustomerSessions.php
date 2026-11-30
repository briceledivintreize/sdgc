<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Services;

use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\QrAccess\Data\CustomerSessionData;
use App\Modules\QrAccess\Models\CustomerSession;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;

final readonly class EloquentCustomerSessions implements CustomerSessions
{
    public function __construct(private TenantContext $context) {}

    public function resolve(?string $plainToken): ?CustomerSessionData
    {
        if ($plainToken === null || ! SecretToken::isWellFormed($plainToken)) {
            return null;
        }

        // Recherche par hash du secret, hors contexte : le jeton désigne lui-même l'établissement.
        $session = $this->context->withoutScope(
            fn (): ?CustomerSession => CustomerSession::query()->where('public_session_token_hash', SecretToken::hash($plainToken))->first(),
        );

        if ($session === null || ! $session->isUsable()) {
            return null;
        }

        $session->forceFill(['last_seen_at' => now()])->save();

        return new CustomerSessionData(
            $session->id,
            $session->organization_id,
            $session->establishment_id,
            $session->table_id,
            $session->table_session_id,
            $session->is_test,
        );
    }

    public function attachTableSession(string $customerSessionId, string $tableSessionId): void
    {
        CustomerSession::query()->whereKey($customerSessionId)->update(['table_session_id' => $tableSessionId, 'updated_at' => now()]);
    }
}
