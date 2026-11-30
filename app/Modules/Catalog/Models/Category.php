<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Catégorie ou sous-catégorie (cahier §6.1 ; R44, R45).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string|null $parent_id
 * @property array<string, string> $name
 * @property array<string, string>|null $description
 * @property string|null $image_path
 * @property string $image_status
 * @property int $sort_order
 * @property string $status
 */
final class Category extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $fillable = ['parent_id', 'name', 'description', 'sort_order', 'status'];

    protected $attributes = ['status' => 'active', 'sort_order' => 0, 'image_status' => 'none'];

    protected function casts(): array
    {
        return ['name' => 'array', 'description' => 'array', 'sort_order' => 'integer'];
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return ['name' => $this->name, 'parent_id' => $this->parent_id, 'status' => $this->status, 'sort_order' => $this->sort_order];
    }
}
