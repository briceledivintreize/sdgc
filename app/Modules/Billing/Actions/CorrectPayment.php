<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Services\InvoiceLedger;
use App\Modules\CashRegister\Contracts\CashDrawer;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Corrections financières (cahier §9.4 ; R138) : un paiement n'est jamais supprimé.
 * Annuler corrige une saisie erronée ; rembourser rend de l'argent reçu. Motif,
 * auteur et heure sont conservés, et journalisés.
 */
final readonly class CorrectPayment
{
    public function __construct(
        private InvoiceLedger $ledger,
        private CashDrawer $drawer,
        private TenantContext $tenant,
        private AuditLogger $audit,
    ) {}

    public function void(string $paymentId, string $userId, string $reason): Payment
    {
        return DB::transaction(function () use ($paymentId, $userId, $reason): Payment {
            [$invoice, $payment] = $this->lock($paymentId);

            if ($payment->status === 'voided') {
                return $payment;
            }

            // Une addition réglée est figée : l'argent rendu passe par un remboursement.
            if ($invoice->status !== 'open') {
                throw new BusinessRuleViolation('invoice_closed', 'Cette addition est réglée : utilisez un remboursement.', 409);
            }

            if (Refund::query()->where('payment_id', $payment->id)->exists()) {
                throw new BusinessRuleViolation('payment_refunded', 'Ce paiement a déjà été remboursé en partie : il ne peut plus être annulé.', 409);
            }

            $this->cashOut($payment, 'payment_void', $payment->amount + $payment->tip_amount, $userId, $reason);

            $payment->forceFill([
                'status' => 'voided',
                'voided_by' => $userId,
                'voided_at' => now(),
                'void_reason' => $reason,
            ])->save();

            $this->audit->record(
                'payment.voided', 'payment', $payment->id,
                $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                ['status' => 'confirmed', 'amount' => $payment->amount], ['status' => 'voided', 'reason' => $reason], $userId,
            );
            $invoice->unsetRelation('payments');
            $this->ledger->bump($invoice, 'PaymentVoided', ['payment_id' => $payment->id, 'reason' => $reason]);

            return $payment;
        });
    }

    public function refund(string $paymentId, string $userId, int $amount, string $reason): Refund
    {
        return DB::transaction(function () use ($paymentId, $userId, $amount, $reason): Refund {
            [$invoice, $payment] = $this->lock($paymentId);

            if ($payment->status !== 'confirmed') {
                throw new BusinessRuleViolation('payment_voided', 'Ce paiement est annulé : il n’y a rien à rembourser.', 409);
            }

            $alreadyRefunded = (int) Refund::query()->where('payment_id', $payment->id)->sum('amount');
            $refundable = $payment->amount - $alreadyRefunded;

            if ($amount > $refundable) {
                throw new BusinessRuleViolation(
                    'refund_exceeds_payment',
                    'Le remboursement dépasse ce qui reste remboursable sur ce paiement.',
                    422,
                    ['refundable' => Money::of($refundable, $payment->currency)->toApi()],
                );
            }

            // Addition ouverte : on ne rembourse que le trop-perçu (commande annulée après paiement).
            if ($invoice->status === 'open') {
                $credit = -$this->ledger->amounts($invoice)['balance'];

                if ($amount > $credit) {
                    throw new BusinessRuleViolation(
                        'refund_not_allowed',
                        'Sur une addition ouverte, seul le trop-perçu peut être remboursé.',
                        409,
                        ['credit' => Money::of(max(0, $credit), $payment->currency)->toApi()],
                    );
                }
            }

            $sessionId = $this->cashOut($payment, 'refund_out', $amount, $userId, $reason, deferId: true);

            $refund = Refund::query()->create([
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'cash_session_id' => $sessionId,
                'amount' => $amount,
                'currency' => $payment->currency,
                'method' => $payment->method,
                'reason' => $reason,
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            if ($payment->method === 'cash' && $sessionId !== null) {
                $this->drawer->record($sessionId, 'refund_out', $amount, 'refund', $refund->id, $userId, $reason);
            }

            $this->audit->record(
                'payment.refunded', 'payment', $payment->id,
                $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                null, ['refund_id' => $refund->id, 'amount' => $amount, 'reason' => $reason], $userId,
            );
            $invoice->unsetRelation('refunds');
            $this->ledger->bump($invoice, 'PaymentRefunded', ['refund_id' => $refund->id, 'amount' => $amount]);
            $this->ledger->settleIfBalanced($invoice, $userId);

            return $refund;
        });
    }

    /** @return array{0: Invoice, 1: Payment} */
    private function lock(string $paymentId): array
    {
        $invoiceId = Str::isUuid($paymentId) ? Payment::query()->whereKey($paymentId)->value('invoice_id') : null;

        if (! is_string($invoiceId)) {
            throw new NotFoundHttpException;
        }

        $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoiceId);
        $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

        return [$invoice, $payment];
    }

    /**
     * Sortie de caisse pour un paiement en espèces : une caisse ouverte est exigée.
     * Avec $deferId, seul l'identifiant de session est renvoyé (le mouvement est écrit après).
     */
    private function cashOut(Payment $payment, string $type, int $amount, string $userId, string $reason, bool $deferId = false): ?string
    {
        $sessionId = $this->drawer->lockOpenSessionId();

        if ($payment->method !== 'cash') {
            return $sessionId;
        }

        if ($sessionId === null) {
            throw new BusinessRuleViolation('cash_session_required', 'La caisse est fermée : ouvrez-la pour sortir les espèces.', 409);
        }

        if (! $deferId) {
            $this->drawer->record($sessionId, $type === 'payment_void' ? 'payment_void' : 'refund_out', $amount, 'payment', $payment->id, $userId, $reason);
        }

        return $sessionId;
    }
}
