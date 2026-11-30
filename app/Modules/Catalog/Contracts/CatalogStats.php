<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

interface CatalogStats
{
    /** R47 : la devise d'un établissement est figée dès qu'il a un produit. */
    public function hasProducts(string $establishmentId): bool;
}
