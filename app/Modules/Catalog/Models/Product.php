<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Support\Money\Money;
use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Produit du catalogue (cahier §6.1, §14.3 ; R46 à R51).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $category_id
 * @property array<string, string> $name
 * @property array<string, string>|null $description
 * @property string|null $image_path
 * @property string $image_status
 * @property string|null $sku
 * @property int $base_price
 * @property string $currency
 * @property string $availability_status
 * @property int|null $preparation_time_minutes
 * @property string|null $preparation_station_id
 * @property string|null $tax_rule_id
 * @property int $sort_order
 * @property int|null $max_quantity_per_order
 * @property list<string> $allergens
 * @property list<string> $tags
 */
final class Product extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $fillable = [
        'category_id', 'name', 'description', 'sku', 'base_price', 'currency', 'availability_status',
        'preparation_time_minutes', 'preparation_station_id', 'tax_rule_id', 'sort_order',
        'max_quantity_per_order', 'allergens', 'tags',
    ];

    protected $attributes = [
        'availability_status' => 'hidden',
        'sort_order' => 0,
        'image_status' => 'none',
        'allergens' => '[]',
        'tags' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'base_price' => 'integer',
            'preparation_time_minutes' => 'integer',
            'max_quantity_per_order' => 'integer',
            'sort_order' => 'integer',
            'allergens' => 'array',
            'tags' => 'array',
        ];
    }

    /** @return HasMany<ProductOptionGroup, $this> */
    public function optionGroups(): HasMany
    {
        return $this->hasMany(ProductOptionGroup::class)->orderBy('sort_order');
    }

    /** @return HasMany<ProductAvailabilityWindow, $this> */
    public function availabilityWindows(): HasMany
    {
        return $this->hasMany(ProductAvailabilityWindow::class)->orderBy('weekday')->orderBy('starts_at');
    }

    public function price(): Money
    {
        return Money::of($this->base_price, $this->currency);
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'category_id' => $this->category_id,
            'price' => $this->price()->toDecimalString(),
            'currency' => $this->currency,
            'availability_status' => $this->availability_status,
            'preparation_station_id' => $this->preparation_station_id,
            'tax_rule_id' => $this->tax_rule_id,
        ];
    }
}
