<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\StationDirectory;
use App\Modules\Catalog\Data\StationData;
use App\Modules\Catalog\Models\PreparationStation;
use Illuminate\Support\Str;

final class EloquentStationDirectory implements StationDirectory
{
    public function all(): array
    {
        return array_values(PreparationStation::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (PreparationStation $s): StationData => self::data($s))
            ->all());
    }

    public function find(string $stationId): ?StationData
    {
        $station = Str::isUuid($stationId) ? PreparationStation::query()->find($stationId) : null;

        return $station === null ? null : self::data($station);
    }

    public function defaultStation(): ?StationData
    {
        $station = PreparationStation::query()->where('is_default', true)->where('status', 'active')->first();

        return $station === null ? null : self::data($station);
    }

    private static function data(PreparationStation $station): StationData
    {
        return new StationData(
            id: $station->id,
            name: $station->name,
            type: $station->station_type,
            isDefault: $station->is_default,
            isActive: $station->status === 'active',
        );
    }
}
