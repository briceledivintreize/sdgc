<?php

declare(strict_types=1);

namespace App\Modules\Ordering\States;

/**
 * Statut global déduit des lignes, après acceptation (docs/01-architecture.md §7.2 ;
 * cahier §7.2 ; scénarios 4 et 5). Les lignes annulées sont ignorées.
 *
 * Les statuts posés par une action explicite (submitted, accepted, rejected,
 * on_hold, cancelled, closed) ne sont jamais déduits : null est renvoyé quand les
 * lignes ne permettent pas de conclure.
 */
final class OrderStatusDeriver
{
    /** @param list<OrderItemStatus> $items */
    public static function derive(array $items): ?OrderStatus
    {
        $active = array_values(array_filter($items, fn (OrderItemStatus $s): bool => $s !== OrderItemStatus::Cancelled));

        if ($active === []) {
            return null;
        }

        $count = fn (OrderItemStatus ...$statuses): int => count(array_filter($active, fn (OrderItemStatus $s): bool => in_array($s, $statuses, true)));
        $total = count($active);
        $delivered = $count(OrderItemStatus::Delivered);
        $readyOrDelivered = $count(OrderItemStatus::Ready, OrderItemStatus::Delivered);

        return match (true) {
            $delivered === $total => OrderStatus::Delivered,
            $delivered > 0 => OrderStatus::PartiallyDelivered,
            $readyOrDelivered === $total => OrderStatus::Ready,
            $readyOrDelivered > 0 => OrderStatus::PartiallyReady,
            $count(OrderItemStatus::InPreparation) > 0 => OrderStatus::InPreparation,
            default => null,
        };
    }
}
