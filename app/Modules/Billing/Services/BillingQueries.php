<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\CollectionStats;
use App\Modules\Billing\Contracts\OrderSettlement;
use App\Modules\Billing\Contracts\SessionBalances;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceOrder;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Ordering\Contracts\OrderBillingSource;
use App\Modules\Ordering\Data\BillableOrder;
use DateTimeInterface;
use Illuminate\Support\Str;

/** Lectures de la facturation pour les autres modules (contrats publics). */
final readonly class BillingQueries implements CollectionStats, OrderSettlement, SessionBalances
{
    public function __construct(
        private InvoiceLedger $ledger,
        private OrderBillingSource $orders,
    ) {}

    public function isSettled(string $orderId): bool
    {
        $invoiceId = InvoiceOrder::query()->where('order_id', $orderId)->value('invoice_id');

        return is_string($invoiceId) && Invoice::query()->whereKey($invoiceId)->where('status', 'paid')->exists();
    }

    public function forCashSession(string $cashSessionId): array
    {
        $payments = Payment::query()->where('cash_session_id', $cashSessionId)->get();

        return [
            'by_method' => self::byMethod($payments->where('status', 'confirmed')->all()),
            'tips' => (int) $payments->where('status', 'confirmed')->sum('tip_amount'),
            'refunds' => (int) Refund::query()->where('cash_session_id', $cashSessionId)->sum('amount'),
            'voided' => (int) $payments->where('status', 'voided')->sum('amount'),
        ];
    }

    public function forPeriod(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $confirmed = Payment::query()->where('status', 'confirmed')->where('paid_at', '>=', $from)->where('paid_at', '<', $to)->get();
        $voided = Payment::query()->where('status', 'voided')->where('voided_at', '>=', $from)->where('voided_at', '<', $to)->get();
        $refunds = Refund::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->get();
        $refunded = (int) $refunds->sum('amount');

        return [
            'collected' => (int) $confirmed->sum('amount') - $refunded,
            'tips' => (int) $confirmed->sum('tip_amount'),
            'refunds' => ['count' => $refunds->count(), 'amount' => $refunded],
            'voided' => ['count' => $voided->count(), 'amount' => (int) $voided->sum('amount')],
            'by_method' => self::byMethod($confirmed->all()),
        ];
    }

    public function openBalance(): int
    {
        $total = 0;

        foreach (Invoice::query()->where('status', 'open')->with(['links', 'payments', 'refunds'])->get() as $invoice) {
            $total += max(0, $this->ledger->amounts($invoice)['balance']);
        }

        return $total;
    }

    public function invoicedOrderIds(array $orderIds): array
    {
        return array_values(InvoiceOrder::query()->whereIn('order_id', array_values(array_filter($orderIds, Str::isUuid(...))))
            ->pluck('order_id')->map(fn (mixed $id): string => (string) $id)->all());
    }

    public function paymentRows(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $payments = Payment::query()->where('paid_at', '>=', $from)->where('paid_at', '<', $to)->orderBy('paid_at')->get();
        $numbers = Invoice::query()->whereIn('id', $payments->pluck('invoice_id')->unique()->values())->pluck('invoice_number', 'id');
        $refunds = Refund::query()->whereIn('payment_id', $payments->pluck('id'))->selectRaw('payment_id, sum(amount) as total')
            ->groupBy('payment_id')->pluck('total', 'payment_id');

        return array_values($payments->map(fn (Payment $p): array => [
            'paid_at' => $p->paid_at->toIso8601String(),
            'invoice_number' => (string) ($numbers[$p->invoice_id] ?? ''),
            'method' => $p->method,
            'status' => $p->status,
            'amount' => $p->amount,
            'tip' => $p->tip_amount,
            'refunded' => (int) ($refunds[$p->id] ?? 0),
            'reference' => $p->reference,
            'received_by' => $p->received_by,
            'currency' => $p->currency,
        ])->all());
    }

    public function forTableSession(string $tableSessionId): array
    {
        $unpaid = 0;
        $invoices = Invoice::query()->where('table_session_id', $tableSessionId)->where('status', 'open')->with(['links', 'payments', 'refunds'])->get();

        foreach ($invoices as $invoice) {
            $unpaid += max(0, $this->ledger->amounts($invoice)['balance']);
        }

        $billable = $this->orders->billableForSession($tableSessionId);
        $billed = $this->invoicedOrderIds(array_map(fn (BillableOrder $o): string => $o->id, $billable));
        $unbilled = array_values(array_filter($billable, fn (BillableOrder $o): bool => ! in_array($o->id, $billed, true)));

        return [
            'unpaid' => $unpaid + array_sum(array_map(fn (BillableOrder $o): int => $o->total, $unbilled)),
            'unbilled_orders' => count($unbilled),
            'currency' => $billable[0]->currency ?? ($invoices->first()->currency ?? 'XAF'),
        ];
    }

    /**
     * @param  array<int, Payment>  $payments
     * @return array<string, array{count: int, amount: int}>
     */
    private static function byMethod(array $payments): array
    {
        $result = [];

        foreach ($payments as $p) {
            $result[$p->method] ??= ['count' => 0, 'amount' => 0];
            $result[$p->method]['count']++;
            $result[$p->method]['amount'] += $p->amount;
        }

        ksort($result);

        return $result;
    }
}
