<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Poste de préparation (cahier §6.3 ; R55 à R57).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $name
 * @property string $station_type
 * @property bool $is_default
 * @property string $status
 * @property int $sort_order
 */
final class PreparationStation extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const TYPES = ['kitchen', 'bar', 'pastry', 'pickup', 'other'];

    protected $fillable = ['name', 'station_type', 'is_default', 'status', 'sort_order'];

    protected $attributes = ['is_default' => false, 'status' => 'active', 'sort_order' => 0];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return ['name' => $this->name, 'station_type' => $this->station_type, 'is_default' => $this->is_default, 'status' => $this->status];
    }
}
