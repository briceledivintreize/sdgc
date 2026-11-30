<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Contracts\TableOrders;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\States\OrderStatus;
use Illuminate\Support\Facades\DB;

final class EloquentTableOrders implements TableOrders
{
    public function activeOrderCountForSession(string $tableSessionId): int
    {
        return Order::query()
            ->where('table_session_id', $tableSessionId)
            ->whereNotIn('status', self::finished())
            ->count();
    }

    public function activityByTable(): array
    {
        $result = [];
        $empty = ['active_orders' => 0, 'ready_items' => 0, 'open_issues' => 0];

        $active = Order::query()
            ->whereNotIn('status', self::finished())
            ->select('table_id', DB::raw('count(*) as n'))
            ->groupBy('table_id')
            ->pluck('n', 'table_id');

        foreach ($active as $tableId => $n) {
            $result[(string) $tableId] = [...$empty, 'active_orders' => (int) $n];
        }

        // Lignes prêtes et non servies : la requête porte sur les commandes du contexte tenant.
        $ready = Order::query()
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->where('order_items.status', 'ready')
            ->select('orders.table_id', DB::raw('count(*) as n'))
            ->groupBy('orders.table_id')
            ->pluck('n', 'table_id');

        foreach ($ready as $tableId => $n) {
            $result[(string) $tableId] = [...($result[(string) $tableId] ?? $empty), 'ready_items' => (int) $n];
        }

        $issues = Order::query()
            ->join('order_issues', 'order_issues.order_id', '=', 'orders.id')
            ->where('order_issues.status', 'open')
            ->select('orders.table_id', DB::raw('count(*) as n'))
            ->groupBy('orders.table_id')
            ->pluck('n', 'table_id');

        foreach ($issues as $tableId => $n) {
            $result[(string) $tableId] = [...($result[(string) $tableId] ?? $empty), 'open_issues' => (int) $n];
        }

        return $result;
    }

    /** @return list<string> */
    private static function finished(): array
    {
        return [OrderStatus::Delivered->value, OrderStatus::Closed->value, OrderStatus::Rejected->value, OrderStatus::Cancelled->value];
    }
}
