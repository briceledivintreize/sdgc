<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Contracts;

use App\Modules\Ordering\Data\OrderRef;

interface OrderLookup
{
    /**
     * Commande désignée par son jeton de suivi secret (R83). Fixe le contexte tenant sur
     * son établissement. null si le jeton est inconnu ou mal formé.
     */
    public function byTrackingToken(string $trackingToken): ?OrderRef;

    /**
     * Commandes de l'établissement du contexte tenant.
     *
     * @param  list<string>  $orderIds
     * @return array<string, OrderRef>
     */
    public function find(array $orderIds): array;
}
