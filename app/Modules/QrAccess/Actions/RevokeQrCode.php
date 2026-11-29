<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\QrAccess\Models\CustomerSession;
use App\Modules\QrAccess\Models\TableQrToken;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Révocation explicite (R35) : le QR ne permet plus d'ouvrir de session, et les
 * sessions client ouvertes avec lui sont expirées — un QR révoqué ne permet plus
 * de créer de commande (scénario 17).
 */
final readonly class RevokeQrCode
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    public function __invoke(string $actorId, string $qrCodeId): void
    {
        DB::transaction(function () use ($actorId, $qrCodeId): void {
            $qr = TableQrToken::query()->lockForUpdate()->find($qrCodeId)
                ?? throw new BusinessRuleViolation('qr_code_not_found', 'QR Code introuvable.', 404);

            if (! $qr->isActive()) {
                throw new BusinessRuleViolation('qr_code_already_revoked', 'Ce QR Code est déjà révoqué.', 409);
            }

            $qr->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();

            $ended = CustomerSession::query()
                ->where('qr_token_id', $qr->id)
                ->where('status', 'active')
                ->update(['status' => 'ended', 'ended_at' => now(), 'end_reason' => 'qr_revoked', 'updated_at' => now()]);

            $this->audit->record(
                'qr.revoked', 'qr_code', $qr->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                ['status' => 'active'], ['status' => 'revoked', 'customer_sessions_ended' => $ended], $actorId,
            );
        });
    }
}
