<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Groupe d'options d'un produit (cahier §6.2 ; R52). Toujours lu via son produit,
 * lui-même filtré par le contexte tenant.
 *
 * @property string $id
 * @property string $establishment_id
 * @property string $product_id
 * @property array<string, string> $name
 * @property string $selection_type
 * @property bool $is_required
 * @property int $min_selections
 * @property int $max_selections
 * @property int $sort_order
 */
final class ProductOptionGroup extends Model
{
    use HasUuids;

    protected $fillable = ['establishment_id', 'product_id', 'name', 'selection_type', 'is_required', 'min_selections', 'max_selections', 'sort_order'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'is_required' => 'boolean',
            'min_selections' => 'integer',
            'max_selections' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<ProductOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class, 'option_group_id')->orderBy('sort_order');
    }
}
