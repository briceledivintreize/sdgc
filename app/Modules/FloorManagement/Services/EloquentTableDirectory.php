<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Services;

use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\FloorManagement\Data\TableData;
use App\Modules\FloorManagement\Models\Area;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Support\Collections\Ids;
use App\Support\Tenancy\TenantContext;

final readonly class EloquentTableDirectory implements TableDirectory, TableSessions
{
    public function __construct(private TenantContext $context) {}

    public function find(string $tableId): ?TableData
    {
        $table = ServiceTable::query()->find($tableId);

        return $table === null ? null : $this->toData($table);
    }

    public function findTrusted(string $tableId): ?TableData
    {
        return $this->context->withoutScope(function () use ($tableId): ?TableData {
            $table = ServiceTable::query()->find($tableId);

            return $table === null ? null : $this->toData($table);
        });
    }

    public function idsInContext(): array
    {
        return Ids::of(ServiceTable::query()->pluck('id'));
    }

    public function existingAreaIds(array $areaIds): array
    {
        return $areaIds === [] ? [] : Ids::of(Area::query()->whereIn('id', $areaIds)->pluck('id'));
    }

    public function currentOpenSessionId(string $tableId): ?string
    {
        // Appelé depuis le parcours public : l'identifiant de table vient d'un jeton QR vérifié.
        $ids = $this->context->withoutScope(fn () => TableSession::query()
            ->where('table_id', $tableId)
            ->where('status', 'open')
            ->limit(2)
            ->pluck('id'));

        return $ids->count() === 1 ? (string) $ids->first() : null;
    }

    private function toData(ServiceTable $table): TableData
    {
        $areaName = $this->context->withoutScope(fn () => Area::query()->whereKey($table->area_id)->value('name'));

        return new TableData(
            $table->id,
            $table->organization_id,
            $table->establishment_id,
            $table->area_id,
            is_string($areaName) ? $areaName : '',
            $table->display_name,
            $table->table_type->value,
            $table->status->value,
            $table->table_type->printLabel(),
        );
    }
}
