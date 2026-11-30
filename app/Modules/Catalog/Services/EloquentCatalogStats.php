<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\CatalogStats;
use App\Modules\Catalog\Models\Product;
use App\Support\Tenancy\TenantContext;

final readonly class EloquentCatalogStats implements CatalogStats
{
    public function __construct(private TenantContext $context) {}

    public function hasProducts(string $establishmentId): bool
    {
        return $this->context->withoutScope(
            fn (): bool => Product::query()->where('establishment_id', $establishmentId)->exists(),
        );
    }
}
