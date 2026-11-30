<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Data\OrderableProduct;
use DateTimeImmutable;

/** Lecture du catalogue de l'établissement du contexte tenant, pour le client et la commande. */
interface CatalogReader
{
    /**
     * Produits demandés, lus en base (R72 à R74). Les produits absents (supprimés,
     * d'un autre établissement) ne figurent pas dans le résultat.
     *
     * @param  list<string>  $productIds
     * @return array<string, OrderableProduct>
     */
    public function orderable(array $productIds): array;

    /** Raison d'indisponibilité d'un produit à cet instant, dans cette zone ; null s'il est commandable (R49). */
    public function unavailableReason(OrderableProduct $product, DateTimeImmutable $at, ?string $areaId): ?string;

    /**
     * Menu public (R66 à R68) : structure mise en cache par version du catalogue,
     * disponibilité recalculée pour l'instant et la zone donnés.
     *
     * @return array<string, mixed>
     */
    public function publicMenu(DateTimeImmutable $at, ?string $areaId): array;

    public function currentVersion(): int;
}
