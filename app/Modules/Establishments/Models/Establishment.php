<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Models;

use App\Modules\Establishments\States\EstablishmentType;
use App\Modules\Establishments\States\OrderAcceptanceStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * L'établissement EST le tenant : il n'utilise pas BelongsToEstablishment.
 * Il est toujours lu par identifiant après vérification d'accès.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $slug
 * @property EstablishmentType $type
 * @property string|null $address
 * @property string $timezone
 * @property string $currency
 * @property string|null $country code ISO 3166-1 alpha-2 (décision D2)
 * @property string $locale
 * @property string|null $phone
 * @property string $status
 * @property OrderAcceptanceStatus $order_acceptance_status
 * @property array<string, mixed> $settings
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Establishment extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id', 'name', 'slug', 'type', 'address', 'country', 'timezone', 'currency',
        'locale', 'phone', 'status', 'order_acceptance_status', 'settings',
    ];

    protected $attributes = [
        'status' => 'active',
        'order_acceptance_status' => 'paused',
        'settings' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'type' => EstablishmentType::class,
            'order_acceptance_status' => OrderAcceptanceStatus::class,
            'settings' => 'array',
        ];
    }

    /** @return array<string, mixed> instantané pour le journal d'audit */
    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type->value,
            'address' => $this->address,
            'country' => $this->country,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'locale' => $this->locale,
            'phone' => $this->phone,
            'status' => $this->status,
            'order_acceptance_status' => $this->order_acceptance_status->value,
        ];
    }
}
