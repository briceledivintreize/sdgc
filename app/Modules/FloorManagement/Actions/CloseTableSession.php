<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Billing\Contracts\BalanceWriteOff;
use App\Modules\Billing\Contracts\SessionBalances;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Events\TableSessionClosed;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\FloorManagement\States\TableStatus;
use App\Modules\Ordering\Contracts\TableOrders;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Clôture explicite d'une session de table (règles R29, R30).
 * Phase 6 : refusée si une commande est en cours (R127) ; les demandes en cours sont
 * annulées (R123). Phase 7 : refusée avec un solde restant, sauf décision motivée (R143).
 */
final readonly class CloseTableSession
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private EstablishmentDirectory $establishments,
        private TableOrders $orders,
        private SessionBalances $balances,
        private BalanceWriteOff $writeOff,
    ) {}

    /** @param string|null $leaveBalanceReason R143 : clôture en laissant un solde (permission vérifiée par l'appelant) */
    public function __invoke(string $actorId, string $sessionId, ?string $leaveBalanceReason = null): TableSession
    {
        $settings = $this->establishments->settings($this->context->requireEstablishmentId());

        return DB::transaction(function () use ($actorId, $sessionId, $settings, $leaveBalanceReason): TableSession {
            $session = TableSession::query()->lockForUpdate()->find($sessionId)
                ?? throw new BusinessRuleViolation('table_session_not_found', 'Session de table introuvable.', 404);

            if ($session->status !== 'open') {
                throw new BusinessRuleViolation('table_session_not_open', 'Cette session est déjà clôturée.', 409);
            }

            // R127 : pas de clôture tant qu'une commande de la session est en cours.
            $active = $this->orders->activeOrderCountForSession($session->id);

            if ($active > 0) {
                throw new BusinessRuleViolation(
                    'session_has_active_orders',
                    'Des commandes de cette table sont encore en cours : servez-les ou annulez-les avant de clôturer.',
                    409,
                    ['active_orders' => $active],
                );
            }

            // R143 : pas de clôture avec un solde restant, sauf décision motivée.
            $balance = $this->balances->forTableSession($session->id);

            if ($balance['unpaid'] > 0) {
                if ($leaveBalanceReason === null) {
                    throw new BusinessRuleViolation(
                        'session_has_unpaid_balance',
                        'Cette table a un solde à régler : encaissez-le, ou clôturez en laissant le solde avec un motif.',
                        409,
                        ['unpaid' => Money::of($balance['unpaid'], $balance['currency'])->toApi(), 'unbilled_orders' => $balance['unbilled_orders']],
                    );
                }

                $this->writeOff->leaveBalance($session->id, $actorId, $leaveBalanceReason);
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

            // R123 : les demandes encore ouvertes du groupe sont annulées.
            HandleServiceRequest::cancelPendingForTable($table->id);

            // Synchrone, dans la transaction : expiration des sessions client (R30).
            event(new TableSessionClosed($session->id, $table->id, $session->establishment_id, $session->organization_id));

            return $session;
        });
    }
}
