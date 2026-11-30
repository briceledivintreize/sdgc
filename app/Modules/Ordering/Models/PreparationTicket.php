<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Models;

use App\Modules\Ordering\States\TicketStatus;
use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Ticket de préparation : les lignes d'une commande pour un poste (cahier §7.4,
 * §14.4 ; R86, R93). Créé à l'acceptation.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $order_id
 * @property string|null $preparation_station_id
 * @property string $station_name_snapshot
 * @property TicketStatus $status
 * @property Carbon|null $started_at
 * @property Carbon|null $ready_at
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class PreparationTicket extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('sort_order');
    }
}
