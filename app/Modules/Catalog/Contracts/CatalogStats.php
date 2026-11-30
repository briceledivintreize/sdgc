<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

interface CatalogStats
{
    /** R47 : la devise d'un établissement est figée dès qu'il a un produit. */
    public function hasProducts(string $establishmentId): bool;

    /** R85 : les commandes ne s'ouvrent que si au moins un produit est en vente. */
    public function hasProductOnSale(string $establishmentId): bool;
}
