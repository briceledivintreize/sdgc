<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Ordering\Actions\AcceptOrder;
use App\Modules\Ordering\Actions\CancelOrder;
use App\Modules\Ordering\Actions\ChangeOrderPriority;
use App\Modules\Ordering\Actions\HoldOrder;
use App\Modules\Ordering\Actions\RejectOrder;
use App\Modules\Ordering\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Décisions du personnel sur une commande (cahier §7.2, §7.3, §15.2 ; R86 à R92).
 * Chaque action vérifie sa permission ; l'état est revérifié sous verrou par l'action.
 * La réponse renvoie le détail à jour de la commande.
 */
final class OrderActionController extends Controller
{
    public function accept(Request $request, string $establishment, string $order, AcceptOrder $accept, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::OrdersAccept);

        return self::respond($accept($order, $userId), $tables, $users);
    }

    public function reject(Request $request, string $establishment, string $order, RejectOrder $reject, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::OrdersAccept);

        return self::respond($reject($order, $userId, self::reason($request)), $tables, $users);
    }

    public function hold(Request $request, string $establishment, string $order, HoldOrder $hold, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::OrdersHold);

        return self::respond($hold->hold($order, $userId, self::reason($request)), $tables, $users);
    }

    public function resume(Request $request, string $establishment, string $order, HoldOrder $hold, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::OrdersHold);

        return self::respond($hold->resume($order, $userId), $tables, $users);
    }

    public function cancel(Request $request, string $establishment, string $order, CancelOrder $cancel, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::OrdersCancel);

        return self::respond($cancel($order, $userId, self::reason($request)), $tables, $users);
    }

    public function priority(Request $request, string $establishment, string $order, ChangeOrderPriority $change, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::OrdersPrioritize);

        $data = $request->validate([
            'priority' => ['required', Rule::in(['normal', 'urgent'])],
        ]);
        $priority = $data['priority'] === 'urgent' ? Order::PRIORITY_URGENT : Order::PRIORITY_NORMAL;

        return self::respond($change($order, $userId, $priority, self::reason($request)), $tables, $users);
    }

    /** Motif obligatoire (§7.2, §7.3) : 3 à 255 caractères. */
    private static function reason(Request $request): string
    {
        /** @var array{reason: string} $data */
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        return $data['reason'];
    }

    private static function respond(Order $order, TableDirectory $tables, UserDirectory $users): JsonResponse
    {
        return new JsonResponse(['data' => OrderController::detail($order->fresh() ?? $order, $tables, $users)]);
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
