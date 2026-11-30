<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

/** Articles sous leur seuil, pour le tableau de bord (§11.1 ; R167). */
interface StockAlerts
{
    /** @return list<array{name: string, quantity: string, threshold: string, unit: string}> */
    public function low(): array;
}
