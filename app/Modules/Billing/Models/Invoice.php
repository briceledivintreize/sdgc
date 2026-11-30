<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Addition (cahier §9, §14.6 ; R128 à R133). Distincte de la commande et du paiement.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string|null $table_session_id
 * @property string $mode per_order | per_table | shared
 * @property string $invoice_number
 * @property string $status open | paid | void
 * @property string $currency
 * @property int $subtotal
 * @property int $tax_total
 * @property int $discount_total
 * @property int $total
 * @property string|null $issued_by
 * @property Carbon $issued_at
 * @property Carbon|null $closed_at
 * @property string|null $balance_left_reason
 * @property int $version
 */
final class Invoice extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'tax_total' => 'integer',
            'discount_total' => 'integer',
            'total' => 'integer',
            'version' => 'integer',
            'issued_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('created_at');
    }

    /** @return HasMany<InvoiceOrder, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(InvoiceOrder::class)->orderBy('attached_at');
    }
}
