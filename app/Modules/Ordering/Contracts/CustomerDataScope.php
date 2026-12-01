<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Contracts;

use App\Support\Privacy\ErasureScope;

/** docs/15 R197 : commandes d'un client, à partir de l'une d'elles. */
interface CustomerDataScope
{
    /**
     * Périmètre d'effacement à partir d'une commande de l'établissement du contexte.
     * $samePhone : ajoute les commandes passées avec le même téléphone, dans ce même
     * établissement. null si la commande est inconnue.
     */
    public function forOrder(string $orderId, bool $samePhone): ?ErasureScope;
}
