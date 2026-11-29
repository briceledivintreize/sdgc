<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Models;

use App\Modules\FloorManagement\States\TableStatus;
use App\Modules\FloorManagement\States\TableType;
use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table ou place (cahier §5.1, §14.2).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $area_id
 * @property string $display_name
 * @property TableType $table_type
 * @property int $capacity
 * @property TableStatus $status
 * @property string|null $notes
 * @property int $sort_order
 */
final class ServiceTable extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $table = 'service_tables';

    protected $fillable = ['area_id', 'display_name', 'table_type', 'capacity', 'status', 'notes', 'sort_order'];

    protected $attributes = ['status' => 'available', 'table_type' => 'table', 'capacity' => 4, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'table_type' => TableType::class,
            'status' => TableStatus::class,
            'capacity' => 'integer',
        ];
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'area_id' => $this->area_id,
            'display_name' => $this->display_name,
            'table_type' => $this->table_type->value,
            'capacity' => $this->capacity,
            'status' => $this->status->value,
        ];
    }
}
