<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\CatalogReader;
use App\Modules\Catalog\Data\OrderableOption;
use App\Modules\Catalog\Data\OrderableOptionGroup;
use App\Modules\Catalog\Data\OrderableProduct;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PreparationStation;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAvailabilityWindow;
use App\Modules\Catalog\Models\ProductOption;
use App\Modules\Catalog\Models\ProductOptionGroup;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class EloquentCatalogReader implements CatalogReader
{
    public function __construct(
        private TenantContext $context,
        private CatalogVersion $version,
    ) {}

    public function orderable(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $products = Product::query()
            ->whereIn('id', array_values(array_unique($productIds)))
            ->with(['optionGroups.options', 'availabilityWindows'])
            ->get();

        $categories = $this->activeCategories();
        $areas = $this->areaRestrictions($products->pluck('id')->all());
        $defaultStation = PreparationStation::query()->where('is_default', true)->where('status', 'active')->value('id');
        $activeStations = PreparationStation::query()->where('status', 'active')->pluck('id')->all();

        $result = [];

        foreach ($products as $product) {
            // R56 : poste du produit s'il est actif, sinon poste par défaut.
            $station = in_array($product->preparation_station_id, $activeStations, true)
                ? $product->preparation_station_id
                : (is_string($defaultStation) ? $defaultStation : null);

            $result[$product->id] = new OrderableProduct(
                $product->id,
                $product->name,
                $product->base_price,
                $product->currency,
                $product->availability_status,
                $categories[$product->category_id] ?? false,
                self::windows($product),
                $areas[$product->id] ?? [],
                $station,
                $product->tax_rule_id,
                $product->max_quantity_per_order,
                array_values($product->optionGroups->map(fn (ProductOptionGroup $g): OrderableOptionGroup => new OrderableOptionGroup(
                    $g->id,
                    $g->name,
                    $g->selection_type,
                    $g->is_required,
                    $g->min_selections,
                    $g->max_selections,
                    array_values($g->options->map(fn (ProductOption $o): OrderableOption => new OrderableOption(
                        $o->id, $o->name, $o->price_delta, $o->availability_status === 'available',
                    ))->all()),
                ))->all()),
            );
        }

        return $result;
    }

    public function unavailableReason(OrderableProduct $product, DateTimeImmutable $at, ?string $areaId): ?string
    {
        $reason = ProductAvailability::check(
            $product->availabilityStatus, $product->categoriesActive, $product->windows, $product->areaIds, $at, $areaId,
        );

        return $reason === ProductAvailability::AVAILABLE ? null : $reason;
    }

    public function publicMenu(DateTimeImmutable $at, ?string $areaId): array
    {
        $establishmentId = $this->context->requireEstablishmentId();
        $version = $this->version->current();

        /** @var array{categories: list<array<string, mixed>>, products: list<array<string, mixed>>} $structure */
        $structure = Cache::remember(
            "catalog:menu:{$establishmentId}:v{$version}",
            now()->addDay(),
            fn (): array => $this->buildMenuStructure(),
        );

        $products = array_map(function (array $p) use ($at, $areaId): array {
            /** @var list<array{weekday: int, starts_at: string, ends_at: string}> $windows */
            $windows = $p['windows'];
            /** @var list<string> $areas */
            $areas = $p['area_ids'];
            $reason = ProductAvailability::check((string) $p['availability_status'], true, $windows, $areas, $at, $areaId);

            unset($p['windows'], $p['area_ids']);

            return [...$p, 'available' => $reason === ProductAvailability::AVAILABLE, 'unavailable_reason' => $reason === ProductAvailability::AVAILABLE ? null : $reason];
        }, $structure['products']);

        // R51 : un produit réservé à d'autres zones n'apparaît pas du tout pour cette table.
        $products = array_values(array_filter($products, fn (array $p): bool => $p['unavailable_reason'] !== ProductAvailability::AREA_NOT_ALLOWED));

        return ['catalog_version' => $version, 'categories' => $structure['categories'], 'products' => $products];
    }

    public function currentVersion(): int
    {
        return $this->version->current();
    }

    /** @return array{categories: list<array<string, mixed>>, products: list<array<string, mixed>>} */
    private function buildMenuStructure(): array
    {
        $active = $this->activeCategories();
        $categories = Category::query()->orderBy('sort_order')->get()->filter(fn (Category $c): bool => $active[$c->id] ?? false);

        // R67 : publiés uniquement (disponibles ou épuisés), jamais les brouillons.
        $products = Product::query()
            ->whereIn('category_id', $categories->pluck('id'))
            ->whereIn('availability_status', ['available', 'sold_out'])
            ->with(['optionGroups.options', 'availabilityWindows'])
            ->orderBy('sort_order')
            ->get();

        $areas = $this->areaRestrictions($products->pluck('id')->all());

        return [
            'categories' => array_values($categories->map(fn (Category $c): array => [
                'id' => $c->id,
                'parent_id' => $c->parent_id,
                'name' => $c->name,
                'description' => $c->description,
                'image' => CatalogImages::urls($c->image_path, $c->image_status),
            ])->all()),
            'products' => array_values($products->map(fn (Product $p): array => [
                'id' => $p->id,
                'category_id' => $p->category_id,
                'name' => $p->name,
                'description' => $p->description,
                'image' => CatalogImages::urls($p->image_path, $p->image_status),
                'price' => self::money($p->base_price, $p->currency),
                'availability_status' => $p->availability_status,
                'max_quantity' => $p->max_quantity_per_order ?? 99,
                'allergens' => $p->allergens,
                'tags' => $p->tags,
                'windows' => self::windows($p),
                'area_ids' => $areas[$p->id] ?? [],
                'option_groups' => array_values($p->optionGroups->map(fn (ProductOptionGroup $g): array => [
                    'id' => $g->id,
                    'name' => $g->name,
                    'selection_type' => $g->selection_type,
                    'is_required' => $g->is_required,
                    'min_selections' => $g->min_selections,
                    'max_selections' => $g->max_selections,
                    'options' => array_values($g->options->map(fn (ProductOption $o): array => [
                        'id' => $o->id,
                        'name' => $o->name,
                        'price_delta' => self::money($o->price_delta, $p->currency),
                        'available' => $o->availability_status === 'available',
                    ])->all()),
                ])->all()),
            ])->all()),
        ];
    }

    /** @return array<string, bool> catégorie => elle et son parent actifs */
    private function activeCategories(): array
    {
        /** @var Collection<string, Category> $categories */
        $categories = Category::query()->get(['id', 'parent_id', 'status'])->keyBy('id');
        $active = [];

        foreach ($categories as $id => $category) {
            $parent = $category->parent_id !== null ? $categories->get($category->parent_id) : null;
            $active[(string) $id] = $category->status === 'active' && ($category->parent_id === null || ($parent !== null && $parent->status === 'active'));
        }

        return $active;
    }

    /**
     * @param  array<mixed>  $productIds
     * @return array<string, list<string>>
     */
    private function areaRestrictions(array $productIds): array
    {
        $map = [];

        foreach (DB::table('product_area_restrictions')->whereIn('product_id', $productIds)->get(['product_id', 'area_id']) as $row) {
            $map[(string) $row->product_id][] = (string) $row->area_id;
        }

        return $map;
    }

    /** @return list<array{weekday: int, starts_at: string, ends_at: string}> */
    private static function windows(Product $product): array
    {
        return array_values($product->availabilityWindows->map(fn (ProductAvailabilityWindow $w): array => $w->toWindow())->all());
    }

    /** @return array{amount: int, currency: string, decimal: string} */
    private static function money(int $amount, string $currency): array
    {
        return ['amount' => $amount, 'currency' => $currency, 'decimal' => Money::of($amount, $currency)->toDecimalString()];
    }
}
