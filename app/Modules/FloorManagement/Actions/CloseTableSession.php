<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Events\TableSessionClosed;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\FloorManagement\States\TableStatus;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Clôture explicite d'une session de table (règles R29, R30).
 * Les additions impayées seront vérifiées ici à partir de la Phase 7.
 */
final readonly class CloseTableSession
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private EstablishmentDirectory $establishments,
    ) {}

    public function __invoke(string $actorId, string $sessionId): TableSession
    {
        $settings = $this->establishments->settings($this->context->requireEstablishmentId());

        return DB::transaction(function () use ($actorId, $sessionId, $settings): TableSession {
            $session = TableSession::query()->lockForUpdate()->find($sessionId)
                ?? throw new BusinessRuleViolation('table_session_not_found', 'Session de table introuvable.', 404);

            if ($session->status !== 'open') {
                throw new BusinessRuleViolation('table_session_not_open', 'Cette session est déjà clôturée.', 409);
            }

            $table = ServiceTable::query()->lockForUpdate()->findOrFail($session->table_id);

            $session->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $actorId])->save();

            // Avec le partage (R28), la table ne se libère qu'à la clôture de la dernière session.
            $stillOpen = TableSession::query()->where('table_id', $table->id)->where('status', 'open')->exists();

            if (! $stillOpen) {
                $table->status = TableStatus::from($settings->tableStatusAfterClose);
                $table->save();
            }

            $this->audit->record(
                'table_session.closed', 'table_session', $session->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                ['status' => 'open'], ['status' => 'closed', 'table_status' => $table->status->value], $actorId,
            );

            // Synchrone, dans la transaction : expiration des sessions client (R30).
            event(new TableSessionClosed($session->id, $table->id, $session->establishment_id, $session->organization_id));

            return $session;
        });
    }
}
