<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Events\TableSessionOpened;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\FloorManagement\States\TableStatus;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Ouverture d'une session de table (règles R27, R28). */
final readonly class OpenTableSession
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private EstablishmentDirectory $establishments,
        private Authorizer $authorizer,
    ) {}

    public function __invoke(string $actorId, string $tableId, ?int $guestCount, ?string $responsibleUserId): TableSession
    {
        $establishmentId = $this->context->requireEstablishmentId();

        if ($responsibleUserId !== null && ! $this->authorizer->can($responsibleUserId, Permission::TablesOperate, $establishmentId)) {
            throw new BusinessRuleViolation('responsible_not_eligible', 'Ce serveur n’est pas un membre actif pouvant servir en salle.', 422);
        }

        $settings = $this->establishments->settings($establishmentId);

        return DB::transaction(function () use ($actorId, $tableId, $guestCount, $responsibleUserId, $settings): TableSession {
            // Verrou de ligne : deux ouvertures simultanées sur la même table sont sérialisées (R28).
            $table = ServiceTable::query()->lockForUpdate()->findOrFail($tableId);

            if ($table->status === TableStatus::OutOfService) {
                throw new BusinessRuleViolation('table_out_of_service', 'Cette table est hors service.', 409);
            }

            $alreadyOpen = TableSession::query()->where('table_id', $table->id)->where('status', 'open')->exists();

            if ($alreadyOpen && ! $settings->allowSharedTableSessions) {
                throw new BusinessRuleViolation('table_session_already_open', 'Une session est déjà ouverte sur cette table.', 409);
            }

            $session = TableSession::query()->create([
                'table_id' => $table->id,
                'opened_by' => $actorId,
                'responsible_user_id' => $responsibleUserId,
                'guest_count' => $guestCount,
                'status' => 'open',
                'opened_at' => now(),
            ]);

            $table->status = TableStatus::Occupied;
            $table->save();

            $this->audit->record(
                'table_session.opened', 'table_session', $session->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                null, ['table_id' => $table->id, 'guest_count' => $guestCount, 'responsible_user_id' => $responsibleUserId], $actorId,
            );

            event(new TableSessionOpened($session->id, $table->id, $session->establishment_id, $session->organization_id));

            return $session;
        });
    }
}
