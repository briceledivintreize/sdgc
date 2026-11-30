<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Modules\Ordering\States\OrderItemStatus;
use App\Modules\Ordering\States\OrderStatus;
use Illuminate\Support\Facades\DB;

/** Refus d'une commande reçue, avec un motif visible par le client (R87). */
final readonly class RejectOrder
{
    public function __construct(private OrderWorkflow $workflow) {}

    public function __invoke(string $orderId, string $userId, string $reason): Order
    {
        return DB::transaction(function () use ($orderId, $userId, $reason): Order {
            $order = $this->workflow->lock($orderId);
            $this->workflow->transition($order, OrderStatus::Rejected, Actor::staff($userId), $reason);

            foreach ($order->items as $item) {
                $item->status = OrderItemStatus::Cancelled;
                $item->cancelled_reason = $reason;
                $item->save();
            }

            $this->workflow->commit($order, 'OrderRejected', 'OrderStatusChanged', true, ['by' => $userId, 'reason' => $reason]);

            return $order;
        });
    }
}
