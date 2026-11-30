<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Billing\Contracts\BalanceWriteOff;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceOrder;
use App\Modules\Billing\Services\InvoiceLedger;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Ordering\Contracts\OrderBillingSource;
use App\Modules\Ordering\Data\BillableOrder;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Règlement explicite, annulation d'une addition vide, solde laissé à la clôture de la
 * table (R132, R143).
 */
final readonly class ManageInvoice implements BalanceWriteOff
{
    public function __construct(
        private InvoiceLedger $ledger,
        private PrepareInvoice $prepare,
        private OrderBillingSource $orders,
        private EstablishmentDirectory $establishments,
        private TenantContext $tenant,
        private AuditLogger $audit,
    ) {}

    /** Solde nul après l'annulation d'une commande : l'addition peut être réglée. */
    public function settle(string $invoiceId, string $userId): Invoice
    {
        return DB::transaction(function () use ($invoiceId, $userId): Invoice {
            $invoice = $this->lock($invoiceId);

            if ($invoice->status === 'open' && ! $this->ledger->settleIfBalanced($invoice, $userId)) {
                throw new BusinessRuleViolation('invoice_not_balanced', 'Le solde de cette addition n’est pas nul.', 409);
            }

            return $invoice;
        });
    }

    /** R132 : une addition sans montant dû ni paiement peut être annulée. */
    public function void(string $invoiceId, string $userId): Invoice
    {
        return DB::transaction(function () use ($invoiceId, $userId): Invoice {
            $invoice = $this->lock($invoiceId);

            if ($invoice->status === 'void') {
                return $invoice;
            }

            $amounts = $this->ledger->amounts($invoice);

            if ($invoice->status !== 'open' || $amounts['due'] !== 0 || $amounts['paid'] !== 0) {
                throw new BusinessRuleViolation(
                    'invoice_not_voidable',
                    'Seule une addition ouverte, sans montant dû ni paiement, peut être annulée.',
                    409,
                );
            }

            $invoice->forceFill(['status' => 'void', 'closed_at' => now()]);
            $this->ledger->bump($invoice, 'InvoiceVoided');
            $this->audit->record(
                'invoice.voided', 'invoice', $invoice->id,
                $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                ['status' => 'open'], ['status' => 'void'], $userId,
            );

            return $invoice;
        });
    }

    public function leaveBalance(string $tableSessionId, string $userId, string $reason): void
    {
        $mode = $this->establishments->settings($this->tenant->requireEstablishmentId())->billingMode;
        $billable = $this->orders->billableForSession($tableSessionId);
        $billed = InvoiceOrder::query()->whereIn('order_id', array_map(fn (BillableOrder $o): string => $o->id, $billable))
            ->pluck('order_id')->map(fn (mixed $id): string => (string) $id)->all();

        // Les commandes non facturées le deviennent : la dette est inscrite quelque part.
        foreach ($billable as $order) {
            if (! in_array($order->id, $billed, true)) {
                ($this->prepare)($userId, $mode === 'per_order' ? null : $tableSessionId, $mode === 'per_order' ? $order->id : null);

                if ($mode !== 'per_order') {
                    break;
                }
            }
        }

        $invoiceIds = InvoiceOrder::query()
            ->whereIn('order_id', array_map(fn (BillableOrder $o): string => $o->id, $billable))
            ->pluck('invoice_id')->unique()->values()->all();

        foreach (Invoice::query()->whereIn('id', $invoiceIds)->where('status', 'open')->lockForUpdate()->get() as $invoice) {
            $invoice->balance_left_reason = $reason;
            $this->ledger->bump($invoice, 'InvoiceBalanceLeft', ['reason' => $reason]);
            $this->audit->record(
                'invoice.balance_left', 'invoice', $invoice->id,
                $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                null, ['reason' => $reason, 'balance' => $this->ledger->amounts($invoice)['balance']], $userId,
            );
        }
    }

    private function lock(string $invoiceId): Invoice
    {
        return (Str::isUuid($invoiceId) ? Invoice::query()->lockForUpdate()->find($invoiceId) : null)
            ?? throw new NotFoundHttpException;
    }
}
