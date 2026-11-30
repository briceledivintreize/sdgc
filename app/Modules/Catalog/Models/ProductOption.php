<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Option d'un groupe (cahier §6.2 ; R53).
 *
 * @property string $id
 * @property string $establishment_id
 * @property string $option_group_id
 * @property array<string, string> $name
 * @property int $price_delta
 * @property string $availability_status
 * @property int $sort_order
 */
final class ProductOption extends Model
{
    use HasUuids;

    protected $fillable = ['establishment_id', 'option_group_id', 'name', 'price_delta', 'availability_status', 'sort_order'];

    protected function casts(): array
    {
        return ['name' => 'array', 'price_delta' => 'integer', 'sort_order' => 'integer'];
    }
}
