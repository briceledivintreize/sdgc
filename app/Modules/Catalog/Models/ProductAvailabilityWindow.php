<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Plage horaire de disponibilité (R50), dans le fuseau de l'établissement.
 *
 * @property string $id
 * @property string $establishment_id
 * @property string $product_id
 * @property int $weekday
 * @property string $starts_at
 * @property string $ends_at
 */
final class ProductAvailabilityWindow extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['establishment_id', 'product_id', 'weekday', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /** @return array{weekday: int, starts_at: string, ends_at: string} */
    public function toWindow(): array
    {
        return ['weekday' => $this->weekday, 'starts_at' => substr($this->starts_at, 0, 5), 'ends_at' => substr($this->ends_at, 0, 5)];
    }
}
