<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Historique des statuts (R81), en ajout seul.
 *
 * @property string $id
 * @property string $establishment_id
 * @property string $order_id
 * @property string $kind
 * @property array<string, mixed>|null $details
 * @property string|null $from_status
 * @property string $to_status
 * @property string $actor_type
 * @property string|null $changed_by
 * @property string|null $reason
 * @property Carbon $created_at
 */
final class OrderStatusHistory extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'order_status_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('L’historique des statuts est en ajout seul.'));
        self::deleting(fn () => throw new LogicException('L’historique des statuts est en ajout seul.'));
    }
}
