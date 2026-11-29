<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Session de table : période d'occupation (cahier §5.3, §14.2).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $table_id
 * @property string|null $opened_by
 * @property string|null $closed_by
 * @property string|null $responsible_user_id
 * @property int|null $guest_count
 * @property string $status
 * @property Carbon $opened_at
 * @property Carbon|null $closed_at
 */
final class TableSession extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $fillable = ['table_id', 'opened_by', 'closed_by', 'responsible_user_id', 'guest_count', 'status', 'opened_at', 'closed_at'];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'guest_count' => 'integer',
        ];
    }
}
