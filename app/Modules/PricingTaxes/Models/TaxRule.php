<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Règle de taxe (cahier §9.1 ; R58 à R61).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $name
 * @property int $rate_basis_points
 * @property bool $is_default
 * @property string $status
 */
final class TaxRule extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $fillable = ['name', 'rate_basis_points', 'is_default', 'status'];

    protected $attributes = ['is_default' => false, 'status' => 'active'];

    protected function casts(): array
    {
        return ['rate_basis_points' => 'integer', 'is_default' => 'boolean'];
    }

    /** Taux affiché, ex. « 19.25 ». */
    public function ratePercent(): string
    {
        return sprintf('%d.%02d', intdiv($this->rate_basis_points, 100), $this->rate_basis_points % 100);
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return ['name' => $this->name, 'rate' => $this->ratePercent(), 'is_default' => $this->is_default, 'status' => $this->status];
    }
}
