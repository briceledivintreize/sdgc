<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Mouvement de caisse (§9.4 ; R140), en ajout seul. Toujours lu via sa session,
 * elle-même filtrée par le contexte tenant.
 *
 * @property string $id
 * @property string $establishment_id
 * @property string $cash_session_id
 * @property string $type
 * @property string $direction in | out
 * @property int $amount
 * @property string|null $reason
 * @property string|null $reference_type
 * @property string|null $reference_id
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class CashMovement extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Sens de chaque type de mouvement. */
    public const DIRECTIONS = [
        'payment_in' => 'in',
        'deposit' => 'in',
        'payment_void' => 'out',
        'refund_out' => 'out',
        'expense' => 'out',
        'withdrawal' => 'out',
    ];

    /** Mouvements saisis à la main (R140). */
    public const MANUAL = ['deposit', 'expense', 'withdrawal'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Un mouvement de caisse ne se modifie pas : passez un mouvement inverse.'));
        self::deleting(fn () => throw new LogicException('Un mouvement de caisse ne se supprime pas.'));
    }
}
