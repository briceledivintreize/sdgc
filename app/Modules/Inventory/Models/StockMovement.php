<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Mouvement de stock (R165, R166), en ajout seul. Toujours lu via son article,
 * lui-même filtré par le contexte tenant.
 *
 * @property string $id
 * @property string $establishment_id
 * @property string $stock_item_id
 * @property string|null $stock_count_id
 * @property string $type receipt | usage | loss | adjustment
 * @property int $delta_milli
 * @property int $quantity_after_milli
 * @property string|null $reason
 * @property string|null $reference
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class StockMovement extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Mouvements saisis à la main : signe de la variation. */
    public const MANUAL = ['receipt' => 1, 'usage' => -1, 'loss' => -1];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['delta_milli' => 'integer', 'quantity_after_milli' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Un mouvement de stock ne se modifie pas.'));
        self::deleting(fn () => throw new LogicException('Un mouvement de stock ne se supprime pas.'));
    }
}
