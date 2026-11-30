<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Services;

use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\FloorManagement\Data\TableData;
use App\Modules\FloorManagement\Events\TableSessionOpened;
use App\Modules\FloorManagement\Models\Area;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\FloorManagement\States\TableStatus;
use App\Support\Collections\Ids;
use App\Support\Errors\BusinessRuleViolation;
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

    public function findMany(array $tableIds): array
    {
        if ($tableIds === []) {
            return [];
        }

        $tables = ServiceTable::query()->whereIn('id', array_values(array_unique($tableIds)))->get();
        $areas = Area::query()->whereIn('id', $tables->pluck('area_id')->unique()->all())->pluck('name', 'id');
        $result = [];

        foreach ($tables as $table) {
            $areaName = $areas[$table->area_id] ?? '';
            $result[$table->id] = new TableData(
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

        return $result;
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

    public function ensureOpenForOrder(string $tableId, ?string $preferredSessionId): string
    {
        // Verrou sur la table : deux commandes simultanées n'ouvrent pas deux sessions.
        $table = ServiceTable::query()->lockForUpdate()->findOrFail($tableId);

        if ($table->status === TableStatus::OutOfService) {
            throw new BusinessRuleViolation('table_unavailable', 'Cette table est momentanément indisponible. Adressez-vous au personnel.', 409);
        }

        $open = TableSession::query()->where('table_id', $table->id)->where('status', 'open')->orderBy('opened_at')->pluck('id');

        if ($preferredSessionId !== null && $open->contains($preferredSessionId)) {
            return $preferredSessionId;
        }

        if ($open->count() === 1) {
            return (string) $open->first();
        }

        // Aucune session (ou plusieurs, sans moyen de choisir) : une session est ouverte pour ce groupe.
        $session = TableSession::query()->create([
            'table_id' => $table->id,
            'opened_by' => null,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $table->status = TableStatus::Occupied;
        $table->save();

        event(new TableSessionOpened($session->id, $table->id, $session->establishment_id, $session->organization_id));

        return $session->id;
    }

    public function openSessions(): array
    {
        return array_values(TableSession::query()->where('status', 'open')->orderBy('opened_at')->get()
            ->map(fn (TableSession $s): array => ['id' => $s->id, 'table_id' => $s->table_id, 'opened_at' => $s->opened_at->toIso8601String()])
            ->all());
    }

    public function occupiedTableCount(): int
    {
        return TableSession::query()->where('status', 'open')->distinct()->count('table_id');
    }

    public function responsibleUserId(string $tableSessionId): ?string
    {
        $id = TableSession::query()->whereKey($tableSessionId)->value('responsible_user_id');

        return is_string($id) ? $id : null;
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
