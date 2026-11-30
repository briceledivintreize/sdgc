<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Affectation d'une commande à un serveur (cahier §7.5, §14.4 ; R111, R112).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $order_id
 * @property string|null $assigned_user_id
 * @property string|null $assigned_by
 * @property string $status assigned | picked_up | delivered | released
 * @property Carbon $assigned_at
 * @property Carbon|null $picked_up_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $released_at
 */
final class DeliveryAssignment extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const ACTIVE = ['assigned', 'picked_up'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }
}
