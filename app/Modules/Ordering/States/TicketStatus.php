<?php

declare(strict_types=1);

namespace App\Modules\Ordering\States;

/** Statut d'un ticket de préparation (R93), déduit de ses lignes. */
enum TicketStatus: string
{
    case Pending = 'pending';
    case InPreparation = 'in_preparation';
    case Ready = 'ready';
    case Cancelled = 'cancelled';

    /**
     * Prêt quand toutes les lignes actives sont prêtes ; en préparation dès qu'une
     * ligne a avancé ; annulé quand il n'a plus de ligne active.
     *
     * @param  list<OrderItemStatus>  $items
     */
    public static function fromItems(array $items): self
    {
        $active = array_values(array_filter($items, fn (OrderItemStatus $s): bool => $s !== OrderItemStatus::Cancelled));

        if ($active === []) {
            return self::Cancelled;
        }

        $done = count(array_filter($active, fn (OrderItemStatus $s): bool => in_array($s, [OrderItemStatus::Ready, OrderItemStatus::Delivered], true)));

        return match (true) {
            $done === count($active) => self::Ready,
            $done > 0, in_array(OrderItemStatus::InPreparation, $active, true) => self::InPreparation,
            default => self::Pending,
        };
    }

    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::InPreparation;
    }
}
