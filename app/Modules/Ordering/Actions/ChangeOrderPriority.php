<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Priorité manuelle (cahier §7.3 ; R90) : jamais modifiée en silence, toujours
 * tracée avec l'auteur, l'heure et le motif.
 */
final readonly class ChangeOrderPriority
{
    public function __construct(private OrderWorkflow $workflow) {}

    public function __invoke(string $orderId, string $userId, int $priority, string $reason): Order
    {
        return DB::transaction(function () use ($orderId, $userId, $priority, $reason): Order {
            $order = $this->workflow->lock($orderId);

            if ($order->status->isFinished()) {
                throw new BusinessRuleViolation(
                    'order_finished',
                    'Cette commande est terminée : sa priorité ne peut plus changer.',
                    409,
                    ['status' => $order->status->value],
                );
            }

            if ($order->priority === $priority) {
                return $order;
            }

            $previous = $order->priority;
            $order->priority = $priority;
            $this->workflow->timeline(
                $order, 'priority_changed', $order->status, $order->status, Actor::staff($userId), $reason,
                ['from' => $previous, 'to' => $priority],
            );
            $this->workflow->commit($order, 'OrderPriorityChanged', 'OrderPriorityChanged', false, [
                'by' => $userId, 'from' => $previous, 'to' => $priority, 'reason' => $reason,
            ]);

            return $order;
        });
    }
}
