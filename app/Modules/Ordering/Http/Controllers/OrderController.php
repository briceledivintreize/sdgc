<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Contracts\StationDirectory;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Ordering\Http\OrderPresenter;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\BusinessDay;
use App\Modules\Ordering\States\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Commandes vues par le personnel : historique d'une journée (Phase 4), tableau des
 * commandes en cours et détail (Phase 5). Permission orders.view.
 */
final class OrderController extends Controller
{
    /** Relations des listes : lignes, tickets, affectation en cours, signalements. */
    private const LIST_RELATIONS = ['items', 'tickets', 'activeAssignment', 'issues'];

    /** Commandes terminées affichées sur le tableau (« historique récent », §7.4). */
    private const BOARD_RECENT_FINISHED = 40;

    public function index(Request $request, EstablishmentDirectory $establishments, TableDirectory $tables): JsonResponse
    {
        $this->authorizeFor($request, Permission::OrdersView);
        $establishmentId = $this->tenant()->requireEstablishmentId();

        $filters = $request->validate([
            'business_date' => ['sometimes', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::cases()))],
        ]);

        $today = $this->today($establishments, $establishmentId);
        $date = is_string($filters['business_date'] ?? null) ? $filters['business_date'] : $today;

        $orders = Order::query()
            ->where('business_date', $date)
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->with(self::LIST_RELATIONS)
            ->orderByDesc('order_number')
            ->limit(500)
            ->get();

        return new JsonResponse([
            'data' => $this->presentList($orders, $tables),
            'meta' => ['business_date' => $date, 'today' => $today],
        ]);
    }

    /**
     * Tableau des commandes (§7.3, R91) : toutes les commandes en cours, quelle que soit
     * leur journée (une commande de 04:55 reste visible après la bascule de 05:00),
     * puis les dernières commandes terminées de la journée.
     */
    public function board(Request $request, EstablishmentDirectory $establishments, TableDirectory $tables): JsonResponse
    {
        $this->authorizeFor($request, Permission::OrdersView);
        $establishmentId = $this->tenant()->requireEstablishmentId();
        $finished = [OrderStatus::Delivered->value, OrderStatus::Closed->value, OrderStatus::Rejected->value, OrderStatus::Cancelled->value];

        $active = Order::query()
            ->whereNotIn('status', $finished)
            ->with(self::LIST_RELATIONS)
            ->orderByDesc('priority')
            ->orderBy('submitted_at')
            ->limit(300)
            ->get();

        $today = $this->today($establishments, $establishmentId);
        $recent = Order::query()
            ->whereIn('status', $finished)
            ->where('business_date', $today)
            ->with(self::LIST_RELATIONS)
            ->orderByDesc('updated_at')
            ->limit(self::BOARD_RECENT_FINISHED)
            ->get();

        $settings = $establishments->settings($establishmentId);

        return new JsonResponse([
            'data' => [
                'active' => $this->presentList($active, $tables),
                'recent' => $this->presentList($recent, $tables),
            ],
            'meta' => [
                'server_time' => CarbonImmutable::now()->toIso8601String(),
                'today' => $today,
                'late_warning_minutes' => $settings->lateWarningMinutes,
                'late_alert_minutes' => $settings->lateAlertMinutes,
            ],
        ]);
    }

    public function show(Request $request, string $establishment, string $order, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $this->authorizeFor($request, Permission::OrdersView);

        $model = (Str::isUuid($order) ? Order::query()->with([...self::LIST_RELATIONS, 'history'])->find($order) : null)
            ?? throw new NotFoundHttpException;

        return new JsonResponse(['data' => self::detail($model, $tables, $users)]);
    }

    /** @return array<string, mixed> */
    public static function detail(Order $order, TableDirectory $tables, UserDirectory $users): array
    {
        $order->loadMissing([...self::LIST_RELATIONS, 'history']);
        $actorIds = array_values(array_unique([
            ...array_filter($order->history->pluck('changed_by')->all(), 'is_string'),
            ...OrderPresenter::userIdsOf([$order]),
        ]));

        return OrderPresenter::forStaff($order, $tables->find($order->table_id), $users->names($actorIds), self::stationNames());
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return list<array<string, mixed>>
     */
    private function presentList(Collection $orders, TableDirectory $tables): array
    {
        $tableData = $tables->findMany(array_values(array_unique($orders->pluck('table_id')->all())));
        $stationNames = self::stationNames();
        $userNames = app(UserDirectory::class)->names(OrderPresenter::userIdsOf($orders));

        return array_values($orders->map(fn (Order $o): array => OrderPresenter::forStaffList($o, $tableData[$o->table_id] ?? null, $stationNames, $userNames))->all());
    }

    /** @return array<string, string> poste => nom */
    public static function stationNames(): array
    {
        $names = [];

        foreach (app(StationDirectory::class)->all() as $station) {
            $names[$station->id] = $station->name;
        }

        return $names;
    }

    private function today(EstablishmentDirectory $establishments, string $establishmentId): string
    {
        $establishment = $establishments->find($establishmentId);

        return BusinessDay::dateFor(
            CarbonImmutable::now($establishment->timezone ?? 'UTC'),
            $establishments->settings($establishmentId)->businessDayCutoff,
        );
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
