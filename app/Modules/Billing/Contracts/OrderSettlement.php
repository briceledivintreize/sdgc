<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** État de paiement d'une commande, porté par son addition (§9.1 ; R132). */
interface OrderSettlement
{
    /** La commande appartient-elle à une addition payée ? */
    public function isSettled(string $orderId): bool;
}
