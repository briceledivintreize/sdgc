<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\InvoiceLedger;
use App\Modules\CashRegister\Contracts\CashDrawer;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Enregistrement d'un paiement à la caisse (cahier §9.2 à §9.4 ; R134 à R137 ;
 * scénario 14). Idempotent ; trop-perçu refusé sous verrou de l'addition.
 */
final readonly class RecordPayment
{
    public function __construct(
        private InvoiceLedger $ledger,
        private CashDrawer $drawer,
        private TenantContext $tenant,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{amount: int, tip: int, method: string, reference: string|null, payer_label: string|null}  $input
     * @return array{payment: Payment, replayed: bool}
     */
    public function __invoke(string $invoiceId, string $userId, string $idempotencyKey, array $input): array
    {
        $fingerprint = hash('sha256', json_encode([$invoiceId, $input], JSON_THROW_ON_ERROR));

        $existing = $this->replay($idempotencyKey, $fingerprint);

        if ($existing !== null) {
            return ['payment' => $existing, 'replayed' => true];
        }

        try {
            $payment = DB::transaction(function () use ($invoiceId, $userId, $idempotencyKey, $input, $fingerprint): Payment {
                $invoice = (Str::isUuid($invoiceId) ? Invoice::query()->lockForUpdate()->find($invoiceId) : null)
                    ?? throw new NotFoundHttpException;

                if ($invoice->status !== 'open') {
                    throw new BusinessRuleViolation('invoice_not_open', 'Cette addition est déjà réglée ou annulée.', 409, ['status' => $invoice->status]);
                }

                $balance = $this->ledger->amounts($invoice)['balance'];

                // R136 : jamais plus que le solde ; le pourboire est à part.
                if ($input['amount'] > $balance) {
                    throw new BusinessRuleViolation(
                        'payment_exceeds_balance',
                        'Le montant dépasse le solde de l’addition. Rendez la monnaie, ou saisissez le surplus en pourboire.',
                        422,
                        ['balance' => Money::of(max(0, $balance), $invoice->currency)->toApi()],
                    );
                }

                $cashSessionId = $this->drawer->lockOpenSessionId();

                if ($input['method'] === 'cash' && $cashSessionId === null) {
                    throw new BusinessRuleViolation('cash_session_required', 'La caisse est fermée : ouvrez-la avant d’encaisser des espèces.', 409);
                }

                $payment = Payment::query()->create([
                    'invoice_id' => $invoice->id,
                    'cash_session_id' => $cashSessionId,
                    'amount' => $input['amount'],
                    'tip_amount' => $input['tip'],
                    'currency' => $invoice->currency,
                    'method' => $input['method'],
                    'status' => 'confirmed',
                    'reference' => $input['reference'],
                    'payer_label' => $input['payer_label'],
                    'received_by' => $userId,
                    'paid_at' => now(),
                    'idempotency_key' => $idempotencyKey,
                    'request_fingerprint' => $fingerprint,
                ]);

                // R137 : espèces, entrée en caisse du montant et du pourboire.
                if ($input['method'] === 'cash') {
                    $this->drawer->record($cashSessionId, 'payment_in', $input['amount'] + $input['tip'], 'payment', $payment->id, $userId);
                }

                $this->audit->record(
                    'payment.recorded', 'payment', $payment->id,
                    $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                    null, [
                        'invoice' => $invoice->invoice_number, 'amount' => $input['amount'], 'tip' => $input['tip'],
                        'method' => $input['method'],
                    ], $userId,
                );

                $invoice->unsetRelation('payments');
                $this->ledger->bump($invoice, 'PaymentRecorded', ['payment_id' => $payment->id, 'amount' => $input['amount'], 'method' => $input['method']]);
                $this->ledger->settleIfBalanced($invoice, $userId);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            // R135 : envoi simultané avec la même clé ; la contrainte unique a tranché.
            $payment = $this->replay($idempotencyKey, $fingerprint) ?? throw new NotFoundHttpException;

            return ['payment' => $payment, 'replayed' => true];
        }

        return ['payment' => $payment, 'replayed' => false];
    }

    private function replay(string $idempotencyKey, string $fingerprint): ?Payment
    {
        $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null && ! hash_equals($existing->request_fingerprint, $fingerprint)) {
            throw new BusinessRuleViolation(
                'idempotency_conflict',
                'Ce paiement a déjà été envoyé avec d’autres informations. Rouvrez le formulaire pour en saisir un nouveau.',
                409,
            );
        }

        return $existing;
    }
}
