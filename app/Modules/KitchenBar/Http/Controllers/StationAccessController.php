<?php

declare(strict_types=1);

namespace App\Modules\KitchenBar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Contracts\StationDirectory;
use App\Modules\Catalog\Data\StationData;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\KitchenBar\Contracts\StationAccess;
use App\Modules\KitchenBar\Models\StationAssignment;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\MemberStatus;
use App\Modules\Tenancy\Data\MemberData;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Postes accessibles à l'employé connecté, et attribution du personnel aux postes
 * (docs/09-operations-temps-reel.md R97, R98).
 */
final class StationAccessController extends Controller
{
    public function index(Request $request, StationDirectory $stations, StationAccess $access, Memberships $memberships, UserDirectory $users): JsonResponse
    {
        $userId = self::userId($request);
        $establishmentId = $this->tenant()->requireEstablishmentId();
        $this->authorizer()->authorize($userId, Permission::OrdersView, $establishmentId);

        $viewable = $access->viewableStationIds($userId, $establishmentId);
        $canOperate = $this->authorizer()->can($userId, Permission::KdsOperate, $establishmentId);
        $canManage = $this->authorizer()->can($userId, Permission::TeamManage, $establishmentId);

        $active = array_values(array_filter($stations->all(), fn (StationData $s): bool => $s->isActive));
        $assignments = $canManage
            ? StationAssignment::query()->get()->groupBy('preparation_station_id')
                ->map(fn ($rows): array => $rows->pluck('user_id')->map(fn (mixed $id): string => (string) $id)->values()->all())
                ->all()
            : [];

        $data = [];

        foreach ($active as $station) {
            $visible = $viewable === null || in_array($station->id, $viewable, true);

            // Un gérant voit tous les postes pour les attribuer, même ceux qu'il n'opère pas.
            if (! $visible && ! $canManage) {
                continue;
            }

            $data[] = [
                ...$station->toArray(),
                'can_view' => $visible,
                'can_operate' => $visible && $canOperate,
                ...($canManage ? ['member_ids' => $assignments[$station->id] ?? []] : []),
            ];
        }

        $members = [];

        if ($canManage) {
            $active = array_values(array_filter(
                $memberships->establishmentMembers($establishmentId),
                fn (MemberData $m): bool => $m->status === MemberStatus::Active,
            ));
            $names = $users->names(array_map(fn (MemberData $m): string => $m->userId, $active));
            $members = array_map(fn (MemberData $m): array => ['user_id' => $m->userId, 'name' => $names[$m->userId] ?? ''], $active);
            usort($members, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        }

        return new JsonResponse([
            'data' => $data,
            'meta' => [
                'all_stations' => $viewable === null,
                'can_operate' => $canOperate,
                'can_manage_members' => $canManage,
                'members' => $members,
            ],
        ]);
    }

    /** Remplace la liste du personnel attribué à un poste (R98). */
    public function updateMembers(
        Request $request,
        string $establishment,
        string $station,
        StationDirectory $stations,
        Memberships $memberships,
        AuditLogger $audit,
    ): JsonResponse {
        $userId = self::userId($request);
        $establishmentId = $this->tenant()->requireEstablishmentId();
        $this->authorizer()->authorize($userId, Permission::TeamManage, $establishmentId);

        $target = $stations->find($station) ?? throw new NotFoundHttpException;

        /** @var array{user_ids: list<string>} $data */
        $data = $request->validate([
            'user_ids' => ['present', 'array', 'max:200'],
            'user_ids.*' => ['uuid', 'distinct'],
        ]);
        $userIds = array_values(array_unique($data['user_ids']));

        $unknown = array_values(array_filter(
            $userIds,
            fn (string $id): bool => ! $memberships->isActiveEstablishmentMember($establishmentId, $id),
        ));

        if ($unknown !== []) {
            throw new BusinessRuleViolation(
                'station_member_invalid',
                'Seuls les membres actifs de l’établissement peuvent être attribués à un poste.',
                422,
                ['user_ids' => $unknown],
            );
        }

        $after = DB::transaction(function () use ($target, $userIds, $userId, $establishmentId, $audit): array {
            $before = StationAssignment::query()->where('preparation_station_id', $target->id)
                ->lockForUpdate()->pluck('user_id')->map(fn (mixed $id): string => (string) $id)->sort()->values()->all();

            StationAssignment::query()->where('preparation_station_id', $target->id)
                ->whereNotIn('user_id', $userIds)->delete();

            foreach (array_diff($userIds, $before) as $memberId) {
                StationAssignment::query()->create([
                    'preparation_station_id' => $target->id,
                    'user_id' => $memberId,
                    'assigned_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            $after = $userIds;
            sort($after);

            if ($before !== $after) {
                $audit->record(
                    'kds.station_members_updated', 'preparation_station', $target->id,
                    $this->tenant()->requireOrganizationId(), $establishmentId,
                    ['user_ids' => $before], ['user_ids' => $after], $userId,
                );
            }

            return $after;
        });

        return new JsonResponse(['data' => ['station_id' => $target->id, 'member_ids' => $after]]);
    }

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
