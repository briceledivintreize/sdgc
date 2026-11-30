<?php

declare(strict_types=1);

namespace App\Modules\Ordering\States;

/** Statut propre à chaque ligne (cahier §7.2 : « chaque ligne de commande possède son propre statut »). */
enum OrderItemStatus: string
{
    case Pending = 'pending';
    case InPreparation = 'in_preparation';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::InPreparation, self::Ready, self::Cancelled],
            self::InPreparation => [self::Ready, self::Cancelled],
            self::Ready => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
