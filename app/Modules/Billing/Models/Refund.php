<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Remboursement d'un paiement (§9.4, §14.6 ; R138), en ajout seul.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $payment_id
 * @property string $invoice_id
 * @property string|null $cash_session_id
 * @property int $amount
 * @property string $currency
 * @property string $method
 * @property string $reason
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class Refund extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Un remboursement ne se modifie pas.'));
        self::deleting(fn () => throw new LogicException('Un remboursement ne se supprime pas.'));
    }
}
