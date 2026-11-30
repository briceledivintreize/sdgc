<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\Ordering\Http\OrderPresenter;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\BusinessDay;
use App\Modules\Ordering\States\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Commandes vues par le personnel (Phase 4 : lecture seule ; les actions arrivent
 * en Phase 5). Permission orders.view.
 */
final class OrderController extends Controller
{
    public function index(Request $request, EstablishmentDirectory $establishments, TableDirectory $tables): JsonResponse
    {
        $this->authorizeFor($request, Permission::OrdersView);
        $establishmentId = $this->tenant()->requireEstablishmentId();

        $filters = $request->validate([
            'business_date' => ['sometimes', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::cases()))],
        ]);

        $establishment = $establishments->find($establishmentId);
        $settings = $establishments->settings($establishmentId);
        $today = BusinessDay::dateFor(
            CarbonImmutable::now($establishment->timezone ?? 'UTC'),
            $settings->businessDayCutoff,
        );
        $date = is_string($filters['business_date'] ?? null) ? $filters['business_date'] : $today;

        $orders = Order::query()
            ->where('business_date', $date)
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->with('items')
            ->orderByDesc('order_number')
            ->limit(500)
            ->get();
        $tableData = $tables->findMany(array_values(array_unique($orders->pluck('table_id')->all())));

        return new JsonResponse([
            'data' => $orders->map(fn (Order $o): array => OrderPresenter::forStaffList($o, $tableData[$o->table_id] ?? null))->values(),
            'meta' => ['business_date' => $date, 'today' => $today],
        ]);
    }

    public function show(Request $request, string $establishment, string $order, TableDirectory $tables): JsonResponse
    {
        $this->authorizeFor($request, Permission::OrdersView);
        $model = (Str::isUuid($order) ? Order::query()->with(['items', 'history'])->find($order) : null)
            ?? throw new NotFoundHttpException;

        return new JsonResponse(['data' => OrderPresenter::forStaff($model, $tables->find($model->table_id))]);
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
