<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Services;

use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Establishments\Data\EstablishmentData;
use App\Modules\Establishments\Data\EstablishmentSettings;
use App\Modules\Establishments\Models\Establishment;

final class EloquentEstablishmentDirectory implements EstablishmentDirectory
{
    /** @var array<string, EstablishmentData|null> mémoïsation pour la requête */
    private array $cache = [];

    public function find(string $establishmentId): ?EstablishmentData
    {
        if (array_key_exists($establishmentId, $this->cache)) {
            return $this->cache[$establishmentId];
        }

        $establishment = Establishment::query()->find($establishmentId);

        return $this->cache[$establishmentId] = $establishment === null ? null : new EstablishmentData(
            $establishment->id,
            $establishment->organization_id,
            $establishment->name,
            $establishment->slug,
            $establishment->status,
            $establishment->locale,
            $establishment->currency,
            $establishment->order_acceptance_status->value,
            $establishment->timezone,
        );
    }

    public function settings(string $establishmentId): EstablishmentSettings
    {
        $raw = Establishment::query()->whereKey($establishmentId)->value('settings');
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        return EstablishmentSettings::fromArray(is_array($decoded) ? $decoded : []);
    }

    public function idsInOrganizations(array $organizationIds): array
    {
        if ($organizationIds === []) {
            return [];
        }

        /** @var list<string> */
        return Establishment::query()->whereIn('organization_id', $organizationIds)->pluck('id')->all();
    }
}
