<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * R22 : une table qui a déjà servi (session) ou dont un QR existe n'est pas
 * supprimée, pour préserver l'historique (cahier §0.1 r.4) : on la met hors service.
 */
final readonly class DeleteTable
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    public function __invoke(string $actorId, ServiceTable $table): void
    {
        if (TableSession::query()->where('table_id', $table->id)->exists()) {
            throw new BusinessRuleViolation('table_has_history', 'Cette table a un historique : mettez-la hors service plutôt que de la supprimer.', 409);
        }

        try {
            DB::transaction(function () use ($actorId, $table): void {
                $before = $table->auditSnapshot();
                $table->delete();

                $this->audit->record(
                    'table.deleted', 'table', $table->id,
                    $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                    $before, null, $actorId,
                );
            });
        } catch (QueryException) {
            // Une clé étrangère (QR généré, session client…) protège l'historique.
            throw new BusinessRuleViolation('table_has_history', 'Cette table a un historique : mettez-la hors service plutôt que de la supprimer.', 409);
        }
    }
}
