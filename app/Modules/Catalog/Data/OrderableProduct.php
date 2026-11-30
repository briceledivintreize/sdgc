<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

/**
 * Produit tel que lu pour valider et chiffrer une commande (R72 à R74), à partir
 * de la base — jamais du navigateur ni d'un cache.
 */
final readonly class OrderableProduct
{
    /**
     * @param  array<string, string>  $name
     * @param  list<array{weekday: int, starts_at: string, ends_at: string}>  $windows
     * @param  list<string>  $areaIds
     * @param  list<OrderableOptionGroup>  $optionGroups
     */
    public function __construct(
        public string $id,
        public array $name,
        public int $basePrice,
        public string $currency,
        public string $availabilityStatus,
        public bool $categoriesActive,
        public array $windows,
        public array $areaIds,
        public ?string $stationId,
        public ?string $taxRuleId,
        public ?int $maxQuantity,
        public array $optionGroups,
    ) {}
}
