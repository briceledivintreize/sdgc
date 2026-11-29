<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Zone / espace de l'établissement (cahier §5.1).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $name
 * @property string|null $description
 * @property int $sort_order
 * @property string $status
 */
final class Area extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $fillable = ['name', 'description', 'sort_order', 'status'];

    protected $attributes = ['status' => 'active', 'sort_order' => 0];

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return ['name' => $this->name, 'description' => $this->description, 'sort_order' => $this->sort_order, 'status' => $this->status];
    }
}
