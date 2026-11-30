<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FloorManagement\Actions\HandleServiceRequest;
use App\Modules\FloorManagement\Models\Area;
use App\Modules\FloorManagement\Models\ServiceRequest;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Ordering\Contracts\TableOrders;
use App\Support\Collections\Ids;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Plan de salle en direct et demandes des clients côté personnel (cahier §5.2, §5.3,
 * §16.3 ; R119 à R123, R126).
 */
final class FloorServiceController extends Controller
{
    public function overview(Request $request, TableOrders $orders, UserDirectory $users): JsonResponse
    {
        $this->authorizeFor($request, Permission::FloorView);

        $areas = Area::query()->orderBy('sort_order')->orderBy('name')->get();
        $tables = ServiceTable::query()->orderBy('sort_order')->orderBy('display_name')->get()->groupBy('area_id');
        $sessions = TableSession::query()->where('status', 'open')->orderBy('opened_at')->get()->groupBy('table_id');
        $requests = ServiceRequest::query()->whereIn('status', ServiceRequest::PENDING)->orderBy('created_at')->get()->groupBy('table_id');
        $activity = $orders->activityByTable();
        $names = $users->names(Ids::of($sessions->flatten()->pluck('responsible_user_id')));
        $none = ['active_orders' => 0, 'ready_items' => 0, 'open_issues' => 0];

        return new JsonResponse([
            'data' => $areas->map(fn (Area $area): array => [
                'id' => $area->id,
                'name' => $area->name,
                'tables' => collect($tables->get($area->id, []))->map(fn (ServiceTable $t): array => [
                    ...TableController::present($t),
                    'sessions' => collect($sessions->get($t->id, []))->map(fn (TableSession $s): array => [
                        'id' => $s->id,
                        'opened_at' => $s->opened_at->toIso8601String(),
                        'guest_count' => $s->guest_count,
                        'responsible' => $s->responsible_user_id === null ? null : ($names[$s->responsible_user_id] ?? null),
                    ])->values(),
                    'activity' => $activity[$t->id] ?? $none,
                    'requests' => collect($requests->get($t->id, []))->map(fn (ServiceRequest $r): array => [
                        ...PublicServiceRequestController::present($r),
                    ])->values(),
                ])->values(),
            ])->values(),
            'meta' => ['server_time' => CarbonImmutable::now()->toIso8601String()],
        ]);
    }

    /** Demandes en cours, plus les dernières traitées (R122). */
    public function requests(Request $request, UserDirectory $users): JsonResponse
    {
        $this->authorizeFor($request, Permission::FloorView);

        $pending = ServiceRequest::query()->whereIn('status', ServiceRequest::PENDING)->orderBy('created_at')->limit(200)->get();
        $recent = ServiceRequest::query()->where('status', 'resolved')->where('resolved_at', '>=', now()->subHours(6))
            ->orderByDesc('resolved_at')->limit(20)->get();
        $all = $pending->concat($recent);
        $tables = ServiceTable::query()->whereIn('id', Ids::of($all->pluck('table_id')))->get()->keyBy('id');
        $areaNames = Area::query()->pluck('name', 'id');
        $names = $users->names(Ids::of($all->pluck('acknowledged_by')->concat($all->pluck('resolved_by'))));

        $present = fn (ServiceRequest $r): array => [
            ...PublicServiceRequestController::present($r),
            'table' => ($t = $tables->get($r->table_id)) === null ? null : ['id' => $t->id, 'name' => $t->display_name, 'area' => $areaNames->get($t->area_id)],
            'acknowledged_by' => $r->acknowledged_by === null ? null : ($names[$r->acknowledged_by] ?? null),
            'resolved_by' => $r->resolved_by === null ? null : ($names[$r->resolved_by] ?? null),
        ];

        return new JsonResponse([
            'data' => [
                'pending' => $pending->map($present)->values(),
                'recent' => $recent->map($present)->values(),
            ],
            'meta' => ['server_time' => CarbonImmutable::now()->toIso8601String()],
        ]);
    }

    public function acknowledge(Request $request, string $establishment, string $serviceRequest, HandleServiceRequest $handle): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::ServiceRequestsHandle);

        return new JsonResponse(['data' => PublicServiceRequestController::present($handle->acknowledge($serviceRequest, $userId))]);
    }

    public function resolve(Request $request, string $establishment, string $serviceRequest, HandleServiceRequest $handle): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::ServiceRequestsHandle);

        return new JsonResponse(['data' => PublicServiceRequestController::present($handle->resolve($serviceRequest, $userId))]);
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
