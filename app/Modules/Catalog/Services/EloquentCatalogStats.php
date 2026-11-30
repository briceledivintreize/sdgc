<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\CatalogStats;
use App\Modules\Catalog\Models\Category;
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

    public function hasProductOnSale(string $establishmentId): bool
    {
        return $this->context->withoutScope(fn (): bool => Product::query()
            ->where('establishment_id', $establishmentId)
            ->where('availability_status', 'available')
            ->whereIn('category_id', Category::query()->where('establishment_id', $establishmentId)->where('status', 'active')->select('id'))
            ->exists());
    }

    public function categoriesOf(array $productIds): array
    {
        $products = Product::query()->whereIn('id', $productIds)->get(['id', 'category_id']);
        $categories = Category::query()->whereIn('id', $products->pluck('category_id')->unique()->values())->get()->keyBy('id');
        $result = [];

        foreach ($products as $product) {
            $category = $categories->get($product->category_id);

            if ($category instanceof Category) {
                $result[$product->id] = ['id' => $category->id, 'name' => $category->name];
            }
        }

        return $result;
    }
}
