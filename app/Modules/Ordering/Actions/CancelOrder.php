<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Modules\Ordering\States\OrderItemStatus;
use App\Modules\Ordering\States\OrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * Annulation d'une commande acceptée (cahier §7.2 ; R89, scénario 13) : motif
 * obligatoire, auteur et heure conservés dans le fil de la commande.
 */
final readonly class CancelOrder
{
    public function __construct(private OrderWorkflow $workflow) {}

    public function __invoke(string $orderId, string $userId, string $reason): Order
    {
        return DB::transaction(function () use ($orderId, $userId, $reason): Order {
            $order = $this->workflow->lock($orderId);
            $this->workflow->transition($order, OrderStatus::Cancelled, Actor::staff($userId), $reason);

            foreach ($order->items as $item) {
                if (in_array($item->status, [OrderItemStatus::Delivered, OrderItemStatus::Cancelled], true)) {
                    continue;
                }

                $item->status = OrderItemStatus::Cancelled;
                $item->cancelled_reason = $reason;
                $item->save();
            }

            foreach ($order->tickets as $ticket) {
                $this->workflow->syncTicket($order, $ticket);
            }

            $this->workflow->commit($order, 'OrderCancelled', 'OrderStatusChanged', true, ['by' => $userId, 'reason' => $reason]);

            return $order;
        });
    }
}
