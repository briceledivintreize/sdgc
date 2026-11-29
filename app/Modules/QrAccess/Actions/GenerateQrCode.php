<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\QrAccess\Models\TableQrToken;
use App\Modules\QrAccess\States\QrKind;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Génère le QR d'une table, ou le régénère (règles R32 à R34).
 * Régénérer révoque l'ancien jeton SANS expirer les sessions client en cours :
 * une rotation ne casse pas le service en cours (§4.1).
 */
final readonly class GenerateQrCode
{
    public function __construct(
        private TableDirectory $tables,
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    public function __invoke(string $actorId, string $tableId, QrKind $kind): TableQrToken
    {
        $table = $this->tables->find($tableId)
            ?? throw new BusinessRuleViolation('table_not_found', 'Table introuvable.', 404);

        return DB::transaction(function () use ($actorId, $table, $kind): TableQrToken {
            $current = TableQrToken::query()
                ->where('table_id', $table->id)
                ->where('kind', $kind)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            $current?->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();

            $version = 1 + (int) TableQrToken::query()->where('table_id', $table->id)->where('kind', $kind)->max('token_version');
            $token = SecretToken::generate();

            $qr = TableQrToken::query()->create([
                'table_id' => $table->id,
                'kind' => $kind,
                'public_token_hash' => $token->hash,
                'token_encrypted' => Crypt::encryptString($token->plain),
                'token_version' => $version,
                'status' => 'active',
                'generated_by' => $actorId,
                'generated_at' => now(),
            ]);

            $this->audit->record(
                $current === null ? 'qr.generated' : 'qr.regenerated', 'qr_code', $qr->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $current === null ? null : ['qr_code_id' => $current->id, 'version' => $current->token_version],
                ['table_id' => $table->id, 'kind' => $kind->value, 'version' => $version],
                $actorId,
            );

            return $qr;
        });
    }
}
