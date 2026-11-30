<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceOrder;
use App\Modules\Ordering\Contracts\OrderBillingSource;
use App\Modules\Ordering\Data\BillableOrder;
use App\Support\Events\EventJournal;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use App\Support\Realtime\RealtimeEvent;
use Illuminate\Support\Facades\DB;

/**
 * Comptes d'une addition (docs/11-finance.md R131, R132) : montant dû, payé, solde,
 * rattachement des commandes, règlement. À utiliser DANS une transaction qui a
 * verrouillé l'addition.
 */
final readonly class InvoiceLedger
{
    public function __construct(
        private OrderBillingSource $orders,
        private EventJournal $journal,
    ) {}

    /**
     * @return array{due: int, subtotal: int, tax_total: int, discount_total: int, paid: int, refunded: int, balance: int, orders: list<BillableOrder>}
     */
    public function amounts(Invoice $invoice): array
    {
        $invoice->loadMissing(['links', 'payments', 'refunds']);
        $orders = array_values($this->orders->find(array_values($invoice->links->pluck('order_id')->map(fn (mixed $id): string => (string) $id)->all())));

        if ($invoice->status === 'open') {
            $counted = array_values(array_filter($orders, fn (BillableOrder $o): bool => $o->countsInDue()));
            $due = array_sum(array_map(fn (BillableOrder $o): int => $o->total, $counted));
            $subtotal = array_sum(array_map(fn (BillableOrder $o): int => $o->subtotal, $counted));
            $tax = array_sum(array_map(fn (BillableOrder $o): int => $o->taxTotal, $counted));
            $discount = array_sum(array_map(fn (BillableOrder $o): int => $o->discountTotal, $counted));
        } else {
            // R132 : figés au règlement.
            [$due, $subtotal, $tax, $discount] = [$invoice->total, $invoice->subtotal, $invoice->tax_total, $invoice->discount_total];
        }

        $paid = (int) $invoice->payments->where('status', 'confirmed')->sum('amount');
        $refunded = (int) $invoice->refunds->sum('amount');

        return [
            'due' => $due,
            'subtotal' => $subtotal,
            'tax_total' => $tax,
            'discount_total' => $discount,
            'paid' => $paid,
            'refunded' => $refunded,
            'balance' => $invoice->status === 'open' ? $due - $paid + $refunded : 0,
            'orders' => $orders,
        ];
    }

    /**
     * R129 : rattache les commandes facturables de la session encore non facturées.
     *
     * @param  list<BillableOrder>  $candidates
     * @return int nombre de commandes rattachées
     */
    public function attach(Invoice $invoice, array $candidates): int
    {
        $alreadyBilled = InvoiceOrder::query()
            ->whereIn('order_id', array_map(fn (BillableOrder $o): string => $o->id, $candidates))
            ->pluck('order_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();
        $attached = 0;

        foreach ($candidates as $order) {
            if (! $order->isBillable() || in_array($order->id, $alreadyBilled, true)) {
                continue;
            }

            InvoiceOrder::query()->create([
                'establishment_id' => $invoice->establishment_id,
                'invoice_id' => $invoice->id,
                'order_id' => $order->id,
                'attached_at' => now(),
            ]);
            $attached++;
        }

        if ($attached > 0) {
            $invoice->unsetRelation('links');
        }

        return $attached;
    }

    /**
     * R132 : solde nul, l'addition est payée ; montants figés ; commandes servies clôturées.
     *
     * @return bool l'addition vient d'être réglée
     */
    public function settleIfBalanced(Invoice $invoice, string $userId): bool
    {
        if ($invoice->status !== 'open') {
            return false;
        }

        $amounts = $this->amounts($invoice);

        if ($amounts['balance'] !== 0 || ($amounts['due'] === 0 && $amounts['paid'] === 0)) {
            return false;
        }

        $invoice->forceFill([
            'status' => 'paid',
            'closed_at' => now(),
            'subtotal' => $amounts['subtotal'],
            'tax_total' => $amounts['tax_total'],
            'discount_total' => $amounts['discount_total'],
            'total' => $amounts['due'],
        ]);
        $this->bump($invoice, 'InvoicePaid', ['total' => $amounts['due'], 'paid' => $amounts['paid'] - $amounts['refunded']]);

        $this->orders->closeDeliveredOrders(
            array_map(fn (BillableOrder $o): string => $o->id, $amounts['orders']),
            $userId,
        );

        return true;
    }

    /**
     * Version + 1, journal d'événements, diffusion après validation.
     *
     * @param  array<string, mixed>  $payload
     */
    public function bump(Invoice $invoice, string $event, array $payload = []): void
    {
        $invoice->version++;
        $invoice->save();

        $this->journal->record(
            $invoice->organization_id, $invoice->establishment_id, 'invoice', $invoice->id, $event,
            ['status' => $invoice->status, 'version' => $invoice->version, ...$payload],
            "invoice:{$invoice->id}:v{$invoice->version}",
        );

        // §15.3 « PaymentRecorded » et suivants : l'écran de caisse et la salle se resynchronisent.
        Realtime::afterCommit(new RealtimeEvent($event, [Channels::floor($invoice->establishment_id)], [
            'invoice_id' => $invoice->id,
            'status' => $invoice->status,
            'version' => $invoice->version,
        ]));
    }

    /** R133 : numéro unique par établissement et par année, attribué de façon atomique. */
    public static function nextNumber(string $establishmentId, int $year): string
    {
        $row = DB::selectOne(
            'INSERT INTO invoice_number_counters (establishment_id, year, last_value) VALUES (?, ?, 1)
             ON CONFLICT (establishment_id, year) DO UPDATE SET last_value = invoice_number_counters.last_value + 1
             RETURNING last_value',
            [$establishmentId, $year],
        );
        $value = is_object($row) && isset($row->last_value) ? (int) $row->last_value : 1;

        return sprintf('F-%d-%06d', $year, $value);
    }
}
