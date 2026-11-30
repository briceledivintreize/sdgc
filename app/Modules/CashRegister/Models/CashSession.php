<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Session de caisse (cahier §9.4, §14.6 ; R139 à R142).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $currency
 * @property int $opening_amount
 * @property string $status open | closed
 * @property string|null $opened_by
 * @property Carbon $opened_at
 * @property string|null $closed_by
 * @property Carbon|null $closed_at
 * @property int|null $expected_amount
 * @property int|null $closing_amount
 * @property int|null $discrepancy
 * @property string|null $closing_note
 */
final class CashSession extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opening_amount' => 'integer',
            'expected_amount' => 'integer',
            'closing_amount' => 'integer',
            'discrepancy' => 'integer',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return HasMany<CashMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class)->orderBy('created_at');
    }

    /** Montant attendu = fond initial + entrées − sorties (R141). */
    public function expected(): int
    {
        $in = (int) $this->movements->where('direction', 'in')->sum('amount');
        $out = (int) $this->movements->where('direction', 'out')->sum('amount');

        return $this->opening_amount + $in - $out;
    }
}
