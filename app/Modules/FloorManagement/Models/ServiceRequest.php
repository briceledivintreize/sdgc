<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Demande d'un client à table : appeler un serveur ou demander l'addition
 * (décision D5 ; R119 à R123).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $table_id
 * @property string|null $table_session_id
 * @property string|null $customer_session_id
 * @property string $type call_waiter | bill
 * @property string|null $note
 * @property string $status open | acknowledged | resolved | cancelled
 * @property string|null $acknowledged_by
 * @property Carbon|null $acknowledged_at
 * @property string|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class ServiceRequest extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const TYPES = ['call_waiter', 'bill'];

    public const PENDING = ['open', 'acknowledged'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }
}
