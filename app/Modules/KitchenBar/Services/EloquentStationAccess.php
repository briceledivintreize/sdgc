<?php

declare(strict_types=1);

namespace App\Modules\KitchenBar\Services;

use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\KitchenBar\Contracts\StationAccess;
use App\Modules\KitchenBar\Models\StationAssignment;
use App\Support\Tenancy\TenantContext;

final readonly class EloquentStationAccess implements StationAccess
{
    public function __construct(
        private Authorizer $authorizer,
        private TenantContext $tenant,
    ) {}

    public function viewableStationIds(string $userId, string $establishmentId): ?array
    {
        if (! $this->authorizer->can($userId, Permission::OrdersView, $establishmentId)) {
            return [];
        }

        if ($this->authorizer->can($userId, Permission::KdsAllStations, $establishmentId)) {
            return null;
        }

        // Hors contexte tenant (autorisation d'un canal temps réel) : le filtre sur
        // l'établissement est explicite, et son accès a été vérifié par l'appelant.
        return $this->tenant->withoutScope(fn (): array => array_values(StationAssignment::query()
            ->where('establishment_id', $establishmentId)
            ->where('user_id', $userId)
            ->pluck('preparation_station_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all()));
    }

    public function canView(string $userId, string $establishmentId, string $stationId): bool
    {
        $ids = $this->viewableStationIds($userId, $establishmentId);

        return $ids === null || in_array($stationId, $ids, true);
    }

    public function assignedUserIds(string $establishmentId, string $stationId): array
    {
        return $this->tenant->withoutScope(fn (): array => array_values(StationAssignment::query()
            ->where('establishment_id', $establishmentId)
            ->where('preparation_station_id', $stationId)
            ->pluck('user_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all()));
    }

    public function canOperate(string $userId, string $establishmentId, string $stationId): bool
    {
        return $this->canView($userId, $establishmentId, $stationId)
            && $this->authorizer->can($userId, Permission::KdsOperate, $establishmentId);
    }
}
