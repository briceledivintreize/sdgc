<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\RoleAssignments;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Ordering\Actions\HandleOrderIssue;
use App\Modules\Ordering\Actions\ServeOrder;
use App\Modules\Ordering\Http\OrderPresenter;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\BusinessDay;
use App\Modules\Ordering\States\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Écran « Service » de la salle (cahier §7.5 ; R109 à R118) : commandes à servir,
 * affectation, prise en charge, livraison par ligne, signalements.
 */
final class ServiceController extends Controller
{
    private const RELATIONS = ['items', 'tickets', 'activeAssignment', 'issues'];

    public function index(Request $request, TableDirectory $tables, UserDirectory $users, EstablishmentDirectory $establishments, RoleAssignments $roles): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::OrdersView);
        $establishmentId = $this->tenant()->requireEstablishmentId();

        // R109 : au moins une ligne prête et non servie, en cours de service, ou un signalement ouvert.
        $active = Order::query()
            ->whereNotIn('status', [OrderStatus::Rejected->value, OrderStatus::Cancelled->value, OrderStatus::Closed->value])
            ->where(fn (Builder $q) => $q
                ->whereHas('items', fn (Builder $i) => $i->where('status', 'ready'))
                ->orWhere('status', OrderStatus::OutForDelivery->value)
                ->orWhereHas('issues', fn (Builder $i) => $i->where('status', 'open')))
            ->with(self::RELATIONS)
            ->limit(200)
            ->get();

        $establishment = $establishments->find($establishmentId);
        $today = BusinessDay::dateFor(
            CarbonImmutable::now($establishment->timezone ?? 'UTC'),
            $establishments->settings($establishmentId)->businessDayCutoff,
        );

        // R110 : historique des livraisons de la journée.
        $delivered = Order::query()
            ->where('status', OrderStatus::Delivered->value)
            ->where('business_date', $today)
            ->with([...self::RELATIONS, 'assignments'])
            ->orderByDesc('delivered_at')
            ->limit(30)
            ->get();

        $deliveredBy = [];

        foreach ($delivered as $order) {
            $last = $order->assignments->last();

            if ($last?->assigned_user_id !== null) {
                $deliveredBy[$order->id] = $last->assigned_user_id;
            }
        }

        $all = $active->concat($delivered);
        $names = $users->names(array_values(array_unique([...OrderPresenter::userIdsOf($all), ...array_values($deliveredBy)])));
        $tableData = $tables->findMany(array_values(array_unique($all->pluck('table_id')->all())));

        $rows = array_values($active->map(fn (Order $o): array => OrderPresenter::forService($o, $tableData[$o->table_id] ?? null, $names))->all());
        // R109 : urgentes d'abord, puis la plus ancienne « prête » ; ordre stable.
        usort($rows, fn (array $a, array $b): int => [$b['priority'] === 'urgent', $a['ready_since'] ?? $a['submitted_at'], $a['id']]
            <=> [$a['priority'] === 'urgent', $b['ready_since'] ?? $b['submitted_at'], $b['id']]);

        $canAssign = $this->authorizer()->can($userId, Permission::DeliveryAssign, $establishmentId);

        return new JsonResponse([
            'data' => [
                'to_serve' => $rows,
                'delivered' => array_values($delivered->map(fn (Order $o): array => [
                    'id' => $o->id,
                    'number' => $o->displayNumber(),
                    'table' => ($t = $tableData[$o->table_id] ?? null) === null ? null : ['name' => $t->displayName, 'area' => $t->areaName],
                    'delivered_at' => $o->delivered_at?->toIso8601String(),
                    'delivered_by' => isset($deliveredBy[$o->id]) ? ($names[$deliveredBy[$o->id]] ?? null) : null,
                ])->all()),
            ],
            'meta' => [
                'server_time' => CarbonImmutable::now()->toIso8601String(),
                'can_assign' => $canAssign,
                'can_serve' => $this->authorizer()->can($userId, Permission::DeliveryConfirm, $establishmentId),
                'waiters' => $canAssign ? $this->waiters($establishmentId, $roles, $users) : [],
            ],
        ]);
    }

    /** R111 : affecter à un serveur (delivery.assign), ou s'affecter soi-même (delivery.confirm). */
    public function assign(Request $request, string $establishment, string $order, ServeOrder $serve, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $actorId = self::userId($request);
        /** @var array{user_id?: string} $data */
        $data = $request->validate(['user_id' => ['sometimes', 'uuid']]);
        $waiterId = $data['user_id'] ?? $actorId;

        $this->authorizer()->authorize(
            $actorId,
            $waiterId === $actorId ? Permission::DeliveryConfirm : Permission::DeliveryAssign,
            $this->tenant()->requireEstablishmentId(),
        );

        return self::respond($serve->assign($order, $actorId, $waiterId), $tables, $users);
    }

    public function pickUp(Request $request, string $establishment, string $order, ServeOrder $serve, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::DeliveryConfirm);

        return self::respond($serve->pickUp($order, $userId), $tables, $users);
    }

    public function deliver(Request $request, string $establishment, string $order, ServeOrder $serve, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::DeliveryConfirm);
        /** @var array{item_ids?: list<string>} $data */
        $data = $request->validate([
            'item_ids' => ['sometimes', 'array', 'min:1', 'max:100'],
            'item_ids.*' => ['uuid', 'distinct'],
        ]);

        return self::respond($serve->deliver($order, $userId, $data['item_ids'] ?? null), $tables, $users);
    }

    public function reportIssue(Request $request, string $establishment, string $order, HandleOrderIssue $issues, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::DeliveryConfirm);
        /** @var array{kind: string, item_id?: string|null, note?: string|null} $data */
        $data = $request->validate([
            'kind' => ['required', Rule::in(['missing', 'wrong', 'other'])],
            'item_id' => ['sometimes', 'nullable', 'uuid'],
            'note' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);

        $issue = $issues->report($order, $userId, $data['item_id'] ?? null, $data['kind'], self::blankToNull($data['note'] ?? null));

        return self::respond(HandleOrderIssue::orderOf($issue), $tables, $users, 201);
    }

    public function resolveIssue(Request $request, string $establishment, string $issue, HandleOrderIssue $issues, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = self::userId($request);
        $establishmentId = $this->tenant()->requireEstablishmentId();

        if (! $this->authorizer()->can($userId, Permission::DeliveryConfirm, $establishmentId)) {
            $this->authorizer()->authorize($userId, Permission::OrdersAccept, $establishmentId);
        }

        /** @var array{note?: string|null} $data */
        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:200']]);
        $resolved = $issues->resolve($issue, $userId, self::blankToNull($data['note'] ?? null));

        return self::respond(HandleOrderIssue::orderOf($resolved), $tables, $users);
    }

    /** @return list<array{user_id: string, name: string}> */
    private function waiters(string $establishmentId, RoleAssignments $roles, UserDirectory $users): array
    {
        $ids = array_values(array_filter(
            $roles->staffCandidates($this->tenant()->requireOrganizationId(), $establishmentId),
            fn (string $id): bool => $this->authorizer()->can($id, Permission::DeliveryConfirm, $establishmentId),
        ));

        $names = $users->names($ids);
        $list = array_map(fn (string $id): array => ['user_id' => $id, 'name' => $names[$id] ?? ''], $ids);
        usort($list, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $list;
    }

    private static function respond(Order $order, TableDirectory $tables, UserDirectory $users, int $status = 200): JsonResponse
    {
        $fresh = $order->fresh() ?? $order;

        return new JsonResponse(['data' => OrderController::detail($fresh, $tables, $users)], $status);
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = self::userId($request);
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
