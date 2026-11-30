<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAvailabilityWindow;
use App\Modules\Catalog\Models\ProductOption;
use App\Modules\Catalog\Models\ProductOptionGroup;
use App\Modules\Catalog\Services\CatalogImages;
use App\Modules\Catalog\Services\ProductAvailability;
use App\Support\Money\Money;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Représentation JSON des produits (liste et détail). Les montants sont des entiers + leur forme décimale. */
final class ProductPresenter
{
    /** @return array{amount: int, currency: string, decimal: string} */
    public static function money(int $amount, string $currency): array
    {
        return ['amount' => $amount, 'currency' => $currency, 'decimal' => Money::of($amount, $currency)->toDecimalString()];
    }

    /**
     * @param  array<string, bool>  $activeCategories  identifiant de catégorie => active (parent compris)
     * @return array<string, mixed>
     */
    public static function summary(Product $product, array $activeCategories, DateTimeImmutable $now): array
    {
        $windows = array_values($product->availabilityWindows->map(fn (ProductAvailabilityWindow $w): array => $w->toWindow())->all());
        $reason = ProductAvailability::check(
            $product->availability_status,
            $activeCategories[$product->category_id] ?? false,
            $windows,
            [],
            $now,
        );

        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'name' => $product->name,
            'description' => $product->description,
            'price' => self::money($product->base_price, $product->currency),
            'availability_status' => $product->availability_status,
            // Vue du personnel, hors restriction de zone (R49).
            'orderable_now' => $reason === ProductAvailability::AVAILABLE,
            'unavailable_reason' => $reason === ProductAvailability::AVAILABLE ? null : $reason,
            'image' => CatalogImages::urls($product->image_path, $product->image_status),
            'image_status' => $product->image_status,
            'sku' => $product->sku,
            'preparation_station_id' => $product->preparation_station_id,
            'tax_rule_id' => $product->tax_rule_id,
            'preparation_time_minutes' => $product->preparation_time_minutes,
            'max_quantity_per_order' => $product->max_quantity_per_order,
            'allergens' => $product->allergens,
            'tags' => $product->tags,
            'sort_order' => $product->sort_order,
            'option_groups_count' => $product->option_groups_count ?? null,
        ];
    }

    /**
     * @param  array<string, bool>  $activeCategories
     * @return array<string, mixed>
     */
    public static function detail(Product $product, array $activeCategories, DateTimeImmutable $now): array
    {
        $product->loadMissing(['optionGroups.options', 'availabilityWindows']);

        return [
            ...self::summary($product, $activeCategories, $now),
            'option_groups' => $product->optionGroups->map(fn (ProductOptionGroup $g): array => [
                'id' => $g->id,
                'name' => $g->name,
                'selection_type' => $g->selection_type,
                'is_required' => $g->is_required,
                'min_selections' => $g->min_selections,
                'max_selections' => $g->max_selections,
                'options' => $g->options->map(fn (ProductOption $o): array => [
                    'id' => $o->id,
                    'name' => $o->name,
                    'price_delta' => self::money($o->price_delta, $product->currency),
                    'availability_status' => $o->availability_status,
                ])->values(),
            ])->values(),
            'availability_windows' => $product->availabilityWindows->map(fn (ProductAvailabilityWindow $w): array => $w->toWindow())->values(),
            'area_ids' => DB::table('product_area_restrictions')->where('product_id', $product->id)->orderBy('area_id')->pluck('area_id')->values(),
        ];
    }
}
