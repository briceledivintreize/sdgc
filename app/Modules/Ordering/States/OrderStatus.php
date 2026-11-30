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
            // R95 : une ligne peut être marquée prête sans avoir été commencée.
            self::Accepted => [self::InPreparation, self::PartiallyReady, self::Ready, self::OnHold, self::Cancelled],
            self::InPreparation => [self::PartiallyReady, self::Ready, self::OnHold, self::Cancelled],
            self::PartiallyReady => [self::Ready, self::PartiallyDelivered, self::Cancelled],
            // R89 : annulation possible jusqu'au début de la livraison.
            // R113 : la prise en charge est facultative, la livraison se confirme par ligne.
            self::Ready => [self::OutForDelivery, self::PartiallyDelivered, self::Delivered, self::Cancelled],
            self::OutForDelivery => [self::PartiallyDelivered, self::Delivered],
            self::PartiallyDelivered => [self::Delivered],
            // R88 : la reprise rend le statut déduit des lignes, ou « acceptée ».
            self::OnHold => [self::Accepted, self::InPreparation, self::Cancelled],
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

    /** Statuts terminés pour le tableau des commandes : plus aucune action de préparation. */
    public function isFinished(): bool
    {
        return in_array($this, [self::Delivered, self::Closed, self::Rejected, self::Cancelled], true);
    }

    /** @return list<self> statuts soumis aux seuils de retard : commande pas encore prête (R104) */
    public static function lateCandidates(): array
    {
        return [self::Submitted, self::Accepted, self::OnHold, self::InPreparation, self::PartiallyReady];
    }

    /** §7.2 : toute annulation après acceptation exige un motif, l'auteur et l'heure. */
    public static function requiresReason(self $target): bool
    {
        return in_array($target, [self::Rejected, self::Cancelled, self::OnHold], true);
    }
}
