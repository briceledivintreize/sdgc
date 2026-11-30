<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Paiement enregistré à la caisse (cahier §9.2 à §9.4 ; R134 à R138). Jamais supprimé :
 * il s'annule ou se rembourse, avec motif.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $invoice_id
 * @property string|null $cash_session_id
 * @property int $amount
 * @property int $tip_amount
 * @property string $currency
 * @property string $method cash | card | mobile_money | other
 * @property string $status confirmed | voided
 * @property string|null $reference
 * @property string|null $payer_label
 * @property string|null $received_by
 * @property Carbon $paid_at
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property string|null $voided_by
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 */
final class Payment extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const METHODS = ['cash', 'card', 'mobile_money', 'other'];

    /** R134 : modes dont la référence est obligatoire (ticket du terminal, identifiant de transaction). */
    public const REFERENCE_REQUIRED = ['card', 'mobile_money'];

    protected $guarded = ['id'];

    protected $hidden = ['request_fingerprint'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'tip_amount' => 'integer',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new LogicException('Un paiement ne se supprime jamais : annulez-le ou remboursez-le (§9.4).'));
    }
}
