<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Article de stock (cahier §10, §14.7 ; R164 à R168). Quantités en millièmes.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $name
 * @property string $unit
 * @property int $quantity_milli
 * @property int|null $threshold_milli
 * @property string|null $product_id
 * @property string $status active | archived
 * @property Carbon|null $alerted_at
 * @property Carbon $updated_at
 */
final class StockItem extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity_milli' => 'integer',
            'threshold_milli' => 'integer',
            'alerted_at' => 'datetime',
        ];
    }

    /** R167 : au seuil ou en dessous. */
    public function isLow(): bool
    {
        return $this->threshold_milli !== null && $this->quantity_milli <= $this->threshold_milli;
    }
}
