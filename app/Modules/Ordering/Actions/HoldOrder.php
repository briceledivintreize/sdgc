<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Modules\Ordering\States\OrderStatus;
use App\Modules\Ordering\States\OrderStatusDeriver;
use Illuminate\Support\Facades\DB;

/** Mise en attente et reprise d'une commande (R88). */
final readonly class HoldOrder
{
    public function __construct(private OrderWorkflow $workflow) {}

    public function hold(string $orderId, string $userId, string $reason): Order
    {
        return DB::transaction(function () use ($orderId, $userId, $reason): Order {
            $order = $this->workflow->lock($orderId);
            $this->workflow->transition($order, OrderStatus::OnHold, Actor::staff($userId), $reason);
            $this->workflow->commit($order, 'OrderPutOnHold', 'OrderStatusChanged', true, ['by' => $userId, 'reason' => $reason]);

            return $order;
        });
    }

    public function resume(string $orderId, string $userId): Order
    {
        return DB::transaction(function () use ($orderId, $userId): Order {
            $order = $this->workflow->lock($orderId);

            if ($order->status !== OrderStatus::OnHold) {
                throw OrderWorkflow::invalidTransition($order);
            }

            // Reprise : statut déduit des lignes, ou « acceptée » si rien n'a commencé.
            $target = OrderStatusDeriver::derive(array_values($order->items->map(fn (OrderItem $i) => $i->status)->all()))
                ?? OrderStatus::Accepted;

            $this->workflow->transition($order, $target, Actor::staff($userId));
            $this->workflow->commit($order, 'OrderResumed', 'OrderStatusChanged', true, ['by' => $userId]);

            return $order;
        });
    }
}
