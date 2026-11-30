<?php

declare(strict_types=1);

namespace App\Modules\Ordering\States;

/**
 * Statuts de commande (cahier §7.1 ; R80). DRAFT n'existe que dans le panier du
 * navigateur : une commande n'existe en base qu'à partir de SUBMITTED (§25.2).
 */
enum OrderStatus: string
{
    case Submitted = 'submitted';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case OnHold = 'on_hold';
    case InPreparation = 'in_preparation';
    case PartiallyReady = 'partially_ready';
    case Ready = 'ready';
    case OutForDelivery = 'out_for_delivery';
    case PartiallyDelivered = 'partially_delivered';
    case Delivered = 'delivered';
    case Closed = 'closed';

    /** @return list<self> transitions autorisées depuis ce statut (§7.2) */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Submitted => [self::Accepted, self::Rejected],
            self::Accepted => [self::InPreparation, self::OnHold, self::Cancelled],
            self::InPreparation => [self::PartiallyReady, self::Ready, self::OnHold, self::Cancelled],
            self::PartiallyReady => [self::Ready, self::PartiallyDelivered],
            self::Ready => [self::OutForDelivery],
            self::OutForDelivery => [self::PartiallyDelivered, self::Delivered],
            self::PartiallyDelivered => [self::Delivered],
            self::OnHold => [self::InPreparation],
            self::Delivered => [self::Closed],
            self::Rejected, self::Cancelled, self::Closed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /** §7.2 : toute annulation après acceptation exige un motif, l'auteur et l'heure. */
    public static function requiresReason(self $target): bool
    {
        return in_array($target, [self::Rejected, self::Cancelled, self::OnHold], true);
    }
}
