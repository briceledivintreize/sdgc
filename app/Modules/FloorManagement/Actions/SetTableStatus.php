<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\FloorManagement\States\TableStatus;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use App\Support\Realtime\RealtimeEvent;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Changement manuel de statut (règles R24, R25). La permission est vérifiée par le contrôleur (R26). */
final readonly class SetTableStatus
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    public function __invoke(string $actorId, string $tableId, TableStatus $status): ServiceTable
    {
        if (! $status->isManuallySettable()) {
            throw new BusinessRuleViolation('status_set_by_session', 'Une table devient « occupée » à l’ouverture d’une session.', 422);
        }

        return DB::transaction(function () use ($actorId, $tableId, $status): ServiceTable {
            $table = ServiceTable::query()->lockForUpdate()->findOrFail($tableId);

            if ($table->status === $status) {
                return $table;
            }

            if (TableSession::query()->where('table_id', $table->id)->where('status', 'open')->exists()) {
                throw new BusinessRuleViolation('table_has_open_session', 'Clôturez d’abord la session en cours de cette table.', 409);
            }

            $before = $table->status->value;
            $table->status = $status;
            $table->save();

            // R126 : le plan de salle se met à jour sans rechargement.
            Realtime::afterCommit(new RealtimeEvent('TableStatusChanged', [Channels::floor($table->establishment_id)], ['table_id' => $table->id]));

            $this->audit->record(
                'table.status_changed', 'table', $table->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                ['status' => $before], ['status' => $status->value], $actorId,
            );

            return $table;
        });
    }
}
