<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\CashRegister\Models\CashMovement;
use App\Modules\CashRegister\Models\CashSession;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Events\EventJournal;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use App\Support\Realtime\RealtimeEvent;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Ouverture, mouvements manuels et clôture de la caisse (cahier §9.4 ; R139 à R141 ;
 * scénario 15).
 */
final readonly class OperateCashSession
{
    public function __construct(
        private TenantContext $tenant,
        private AuditLogger $audit,
        private EventJournal $journal,
    ) {}

    public function open(string $userId, int $openingAmount, string $currency): CashSession
    {
        try {
            return DB::transaction(function () use ($userId, $openingAmount, $currency): CashSession {
                if (CashSession::query()->where('status', 'open')->exists()) {
                    throw self::alreadyOpen();
                }

                $session = CashSession::query()->create([
                    'currency' => $currency,
                    'opening_amount' => $openingAmount,
                    'status' => 'open',
                    'opened_by' => $userId,
                    'opened_at' => now(),
                ]);

                $this->audit->record(
                    'cash.opened', 'cash_session', $session->id,
                    $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                    null, ['opening_amount' => $openingAmount], $userId,
                );
                $this->journal->record(
                    $session->organization_id, $session->establishment_id, 'cash_session', $session->id,
                    'CashSessionOpened', ['opening_amount' => $openingAmount], "cash_session:{$session->id}:opened",
                );
                self::broadcast($session);

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            // Deux ouvertures simultanées : l'index unique a tranché (R139).
            throw self::alreadyOpen();
        }
    }

    /** @param 'deposit'|'expense'|'withdrawal' $type */
    public function movement(string $userId, string $type, int $amount, string $reason): CashMovement
    {
        return DB::transaction(function () use ($userId, $type, $amount, $reason): CashMovement {
            $session = $this->lockOpen();

            $movement = CashMovement::query()->create([
                'establishment_id' => $session->establishment_id,
                'cash_session_id' => $session->id,
                'type' => $type,
                'direction' => CashMovement::DIRECTIONS[$type],
                'amount' => $amount,
                'reason' => $reason,
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            $this->audit->record(
                'cash.movement_recorded', 'cash_session', $session->id,
                $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                null, ['type' => $type, 'amount' => $amount, 'reason' => $reason], $userId,
            );
            self::broadcast($session);

            return $movement;
        });
    }

    /** R141 : montant attendu, montant compté, écart ; un écart non nul exige un commentaire. */
    public function close(string $userId, string $sessionId, int $countedAmount, ?string $note): CashSession
    {
        return DB::transaction(function () use ($userId, $sessionId, $countedAmount, $note): CashSession {
            $session = (Str::isUuid($sessionId) ? CashSession::query()->lockForUpdate()->find($sessionId) : null)
                ?? throw new NotFoundHttpException;

            if ($session->status !== 'open') {
                throw new BusinessRuleViolation('cash_session_closed', 'Cette session de caisse est déjà clôturée.', 409);
            }

            $session->load('movements');
            $expected = $session->expected();
            $discrepancy = $countedAmount - $expected;

            if ($discrepancy !== 0 && ($note === null || mb_strlen(trim($note)) < 3)) {
                throw new BusinessRuleViolation(
                    'cash_discrepancy_note_required',
                    'Le montant compté diffère du montant attendu : expliquez l’écart avant de clôturer.',
                    422,
                    ['expected' => $expected, 'discrepancy' => $discrepancy],
                );
            }

            $session->forceFill([
                'status' => 'closed',
                'closed_by' => $userId,
                'closed_at' => now(),
                'expected_amount' => $expected,
                'closing_amount' => $countedAmount,
                'discrepancy' => $discrepancy,
                'closing_note' => $note === null ? null : trim($note),
            ])->save();

            $this->audit->record(
                'cash.closed', 'cash_session', $session->id,
                $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                null, ['expected' => $expected, 'counted' => $countedAmount, 'discrepancy' => $discrepancy], $userId,
            );
            $this->journal->record(
                $session->organization_id, $session->establishment_id, 'cash_session', $session->id,
                'CashSessionClosed', ['expected' => $expected, 'counted' => $countedAmount, 'discrepancy' => $discrepancy],
                "cash_session:{$session->id}:closed",
            );
            self::broadcast($session);

            return $session;
        });
    }

    private function lockOpen(): CashSession
    {
        return CashSession::query()->where('status', 'open')->lockForUpdate()->first()
            ?? throw new BusinessRuleViolation('cash_session_required', 'La caisse est fermée : ouvrez-la d’abord.', 409);
    }

    private static function alreadyOpen(): BusinessRuleViolation
    {
        return new BusinessRuleViolation('cash_session_already_open', 'La caisse est déjà ouverte.', 409);
    }

    private static function broadcast(CashSession $session): void
    {
        Realtime::afterCommit(new RealtimeEvent('CashSessionUpdated', [Channels::floor($session->establishment_id)], [
            'cash_session_id' => $session->id,
            'status' => $session->status,
        ]));
    }
}
