<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Contracts\SalesStats;
use App\Modules\Ordering\Models\DeliveryAssignment;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\PreparationTicket;
use App\Modules\Ordering\States\OrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Formules de docs/11-finance.md R144. Toutes les requêtes portent sur les commandes du
 * contexte tenant (scope global) et excluent les commandes de test (R78).
 */
final class EloquentSalesStats implements SalesStats
{
    /** R130 : statuts exclus des commandes facturables. */
    private const NOT_BILLABLE = ['submitted', 'rejected', 'cancelled'];

    public function summary(string $fromDate, string $toDate): array
    {
        // toBase() : statuts bruts (chaînes), sans conversion en énumération.
        $rows = $this->period($fromDate, $toDate)->toBase()
            ->select('status', DB::raw('count(*) as n'), DB::raw('coalesce(sum(total), 0) as amount'), DB::raw('coalesce(sum(tax_total), 0) as tax'), DB::raw('coalesce(sum(discount_total), 0) as discount'))
            ->groupBy('status')
            ->get();

        $pick = function (array $statuses) use ($rows): array {
            $selected = $rows->whereIn('status', $statuses);

            return ['count' => (int) $selected->sum('n'), 'amount' => (int) $selected->sum('amount')];
        };
        $billable = $rows->whereNotIn('status', self::NOT_BILLABLE);

        return [
            'created' => $pick(array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::cases())),
            'rejected' => $pick(['rejected']),
            'cancelled' => $pick(['cancelled']),
            'delivered' => $pick(['delivered', 'closed']),
            'closed' => $pick(['closed']),
            'billable' => [
                'count' => (int) $billable->sum('n'),
                'amount' => (int) $billable->sum('amount'),
                'tax' => (int) $billable->sum('tax'),
                'discount' => (int) $billable->sum('discount'),
            ],
        ];
    }

    public function byProduct(string $fromDate, string $toDate): array
    {
        $orderIds = $this->period($fromDate, $toDate)->whereNotIn('status', self::NOT_BILLABLE)->select('id');

        $items = OrderItem::query()
            ->whereIn('order_id', $orderIds)
            ->where('status', '!=', 'cancelled')
            ->get(['product_id', 'product_name_snapshot', 'quantity', 'line_total']);

        $grouped = [];

        foreach ($items as $item) {
            // Regroupement par produit ; à défaut (produit supprimé), par nom figé.
            $key = $item->product_id ?? 'name:'.json_encode($item->product_name_snapshot);
            $grouped[$key] ??= ['product_id' => $item->product_id, 'name' => $item->product_name_snapshot, 'quantity' => 0, 'amount' => 0];
            $grouped[$key]['quantity'] += $item->quantity;
            $grouped[$key]['amount'] += $item->line_total;
        }

        $result = array_values($grouped);
        usort($result, fn (array $a, array $b): int => [$b['amount'], $b['quantity']] <=> [$a['amount'], $a['quantity']]);

        return $result;
    }

    public function openBillableTotals(): array
    {
        return Order::query()
            ->where('is_test', false)
            ->whereNotIn('status', [...self::NOT_BILLABLE, 'closed'])
            ->pluck('total', 'id')
            ->mapWithKeys(fn (mixed $total, mixed $id): array => [(string) $id => (int) $total])
            ->all();
    }

    public function operations(string $businessDate): array
    {
        $counts = Order::query()->where('is_test', false)
            ->whereNotIn('status', ['delivered', 'closed', 'rejected', 'cancelled'])
            ->toBase()->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');
        $sum = fn (array $statuses): int => (int) $counts->only($statuses)->sum();

        return [
            'incoming' => $sum(['submitted']),
            'preparing' => $sum(['accepted', 'on_hold', 'in_preparation', 'partially_ready']),
            'ready' => $sum(['ready', 'out_for_delivery', 'partially_delivered']),
            'delivered_today' => Order::query()->where('is_test', false)->where('business_date', $businessDate)
                ->whereIn('status', ['delivered', 'closed'])->count(),
            'late' => Order::query()->where('is_test', false)
                ->whereIn('status', array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::lateCandidates()))
                ->whereNotNull('late_warned_at')->count(),
        ];
    }

    public function stationActivity(string $businessDate): array
    {
        $orderIds = Order::query()->where('is_test', false)->where('business_date', $businessDate)->select('id');
        $tickets = PreparationTicket::query()->whereIn('order_id', $orderIds)->get();
        $result = [];

        foreach ($tickets->groupBy('station_name_snapshot') as $station => $group) {
            $durations = $group->filter(fn (PreparationTicket $t): bool => $t->ready_at !== null)
                ->map(fn (PreparationTicket $t): int => (int) $t->created_at->diffInSeconds($t->ready_at, true));

            $result[] = [
                'station' => (string) $station,
                'tickets' => $group->count(),
                'ready' => $durations->count(),
                'average_seconds' => $durations->isEmpty() ? null : (int) round($durations->avg() ?? 0),
            ];
        }

        usort($result, fn (array $a, array $b): int => strcmp($a['station'], $b['station']));

        return $result;
    }

    public function waiterActivity(string $businessDate): array
    {
        $orderIds = Order::query()->where('is_test', false)->where('business_date', $businessDate)->select('id');

        return DeliveryAssignment::query()
            ->whereIn('order_id', $orderIds)
            ->where('status', 'delivered')
            ->whereNotNull('assigned_user_id')
            ->select('assigned_user_id', DB::raw('count(*) as n'))
            ->groupBy('assigned_user_id')
            ->pluck('n', 'assigned_user_id')
            ->mapWithKeys(fn (mixed $n, mixed $id): array => [(string) $id => (int) $n])
            ->all();
    }

    public function performance(string $fromDate, string $toDate, string $timezone): array
    {
        $base = fn () => $this->period($fromDate, $toDate)->toBase();
        // Expressions SQL littérales : aucune colonne n'est interpolée.
        $seconds = function (string $to, string $from) use ($base): ?int {
            $expression = match ($to) {
                'accepted_at' => 'avg(extract(epoch from (accepted_at - submitted_at))) as s',
                'ready_at' => 'avg(extract(epoch from (ready_at - accepted_at))) as s',
                default => 'avg(extract(epoch from (delivered_at - ready_at))) as s',
            };
            $value = $base()->whereNotNull($to)->whereNotNull($from)->selectRaw($expression)->value('s');

            return $value === null ? null : (int) round((float) $value);
        };

        $billableIds = $this->period($fromDate, $toDate)->whereNotIn('status', self::NOT_BILLABLE)->select('id');

        return [
            'orders' => $base()->count(),
            'average_acceptance_seconds' => $seconds('accepted_at', 'submitted_at'),
            'average_preparation_seconds' => $seconds('ready_at', 'accepted_at'),
            'average_service_seconds' => $seconds('delivered_at', 'ready_at'),
            'rejected_or_cancelled' => $base()->whereIn('status', ['rejected', 'cancelled'])->count(),
            'billable' => $base()->whereNotIn('status', self::NOT_BILLABLE)->count(),
            'with_issue' => (int) DB::table('order_issues')->whereIn('order_id', $billableIds)->distinct()->count('order_id'),
            'late' => $base()->whereNotNull('late_warned_at')->count(),
            'table_sessions' => (int) $base()->distinct()->count('table_session_id'),
            'by_day' => array_values($base()
                ->selectRaw("business_date::text as date, count(*) as orders, coalesce(sum(total) filter (where status not in ('submitted', 'rejected', 'cancelled')), 0) as gross")
                ->groupBy('business_date')->orderBy('business_date')->get()
                ->map(fn (object $r): array => ['date' => (string) $r->date, 'orders' => (int) $r->orders, 'gross' => (int) $r->gross])->all()),
            'by_hour' => array_values($base()
                ->selectRaw('extract(hour from submitted_at at time zone ?)::int as hour, count(*) as orders', [$timezone])
                ->groupByRaw('1')->orderByRaw('1')->get()
                ->map(fn (object $r): array => ['hour' => (int) $r->hour, 'orders' => (int) $r->orders])->all()),
        ];
    }

    public function exportLines(string $fromDate, string $toDate): array
    {
        $orders = $this->period($fromDate, $toDate)->whereNotIn('status', self::NOT_BILLABLE)
            ->with('items')->orderBy('business_date')->orderBy('order_number')->get();
        $rows = [];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ($item->status->value === 'cancelled') {
                    continue;
                }

                $rows[] = [
                    'business_date' => $order->business_date->toDateString(),
                    'number' => $order->displayNumber(),
                    'submitted_at' => $order->submitted_at->toIso8601String(),
                    'table_id' => $order->table_id,
                    'status' => $order->status->value,
                    'product' => $item->product_name_snapshot['fr'] ?? (string) (array_values($item->product_name_snapshot)[0] ?? ''),
                    'options' => implode(', ', array_map(fn (array $o): string => (string) ($o['name']['fr'] ?? ''), $item->options_snapshot)),
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price_snapshot,
                    'line_total' => $item->line_total,
                    'tax_rate_basis_points' => $item->tax_rate_basis_points,
                    'line_tax' => $item->line_tax,
                    'currency' => $order->currency,
                ];
            }
        }

        return $rows;
    }

    /** @return Builder<Order> */
    private function period(string $fromDate, string $toDate): Builder
    {
        return Order::query()->where('is_test', false)->whereBetween('business_date', [$fromDate, $toDate]);
    }
}
