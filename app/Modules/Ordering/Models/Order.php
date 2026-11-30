<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Models;

use App\Modules\Ordering\States\OrderStatus;
use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * Commande client (cahier §7, §14.4 ; R71 à R84).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $table_session_id
 * @property string $table_id
 * @property string|null $customer_session_id
 * @property int $order_number
 * @property Carbon $business_date
 * @property string $public_tracking_token_hash
 * @property string $tracking_token_encrypted
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property string $source
 * @property OrderStatus $status
 * @property int $priority
 * @property int $subtotal
 * @property int $discount_total
 * @property int $tax_total
 * @property int $fees_total
 * @property int $total
 * @property string $currency
 * @property bool $prices_include_tax
 * @property string|null $customer_name
 * @property string|null $customer_phone
 * @property string|null $customer_note
 * @property int $catalog_version
 * @property int $version
 * @property bool $is_test
 * @property Carbon $submitted_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $ready_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $late_warned_at
 * @property Carbon|null $late_alerted_at
 * @property Carbon $updated_at
 */
final class Order extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['public_tracking_token_hash', 'tracking_token_encrypted', 'request_fingerprint'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'business_date' => 'date',
            'prices_include_tax' => 'boolean',
            'is_test' => 'boolean',
            'submitted_at' => 'datetime',
            'accepted_at' => 'datetime',
            'ready_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'late_warned_at' => 'datetime',
            'late_alerted_at' => 'datetime',
            'order_number' => 'integer',
            'priority' => 'integer',
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'tax_total' => 'integer',
            'fees_total' => 'integer',
            'total' => 'integer',
            'catalog_version' => 'integer',
            'version' => 'integer',
        ];
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('sort_order');
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at');
    }

    /**
     * Affectation de livraison en cours (R111), au plus une.
     *
     * @return HasOne<DeliveryAssignment, $this>
     */
    public function activeAssignment(): HasOne
    {
        return $this->hasOne(DeliveryAssignment::class)->whereIn('status', DeliveryAssignment::ACTIVE);
    }

    /** @return HasMany<DeliveryAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class)->orderBy('assigned_at');
    }

    /** @return HasMany<OrderIssue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(OrderIssue::class)->orderBy('created_at');
    }

    /** @return HasMany<PreparationTicket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(PreparationTicket::class)->orderBy('station_name_snapshot');
    }

    public const PRIORITY_NORMAL = 0;

    public const PRIORITY_URGENT = 1;

    /** Niveau de retard signalé par la tâche planifiée (R105), ou null. */
    public function lateLevel(): ?string
    {
        return match (true) {
            $this->late_alerted_at !== null => 'alert',
            $this->late_warned_at !== null => 'warning',
            default => null,
        };
    }

    /** Numéro affiché sur 3 chiffres (R76). */
    public function displayNumber(): string
    {
        return str_pad((string) $this->order_number, 3, '0', STR_PAD_LEFT);
    }

    public function trackingToken(): string
    {
        return Crypt::decryptString($this->tracking_token_encrypted);
    }
}
