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

    /** @return Builder<Order> */
    private function period(string $fromDate, string $toDate): Builder
    {
        return Order::query()->where('is_test', false)->whereBetween('business_date', [$fromDate, $toDate]);
    }
}
