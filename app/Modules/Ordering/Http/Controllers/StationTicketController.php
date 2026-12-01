<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Contracts\StationDirectory;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\KitchenBar\Contracts\StationAccess;
use App\Modules\Ordering\Actions\ProgressPreparation;
use App\Modules\Ordering\Http\OrderPresenter;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\PreparationTicket;
use App\Modules\Ordering\States\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Écran d'un poste de préparation, KDS (cahier §7.4 ; R93 à R97). Accès : voir le
 * contrat StationAccess (orders.view + attribution ou kds.all_stations ; kds.operate
 * pour agir).
 */
final class StationTicketController extends Controller
{
    /** Historique récent du poste : tickets terminés ou annulés des dernières heures. */
    private const RECENT_HOURS = 3;

    private const RECENT_LIMIT = 20;

    public function index(
        Request $request,
        string $establishment,
        string $station,
        StationDirectory $stations,
        StationAccess $access,
        TableDirectory $tables,
        EstablishmentDirectory $establishments,
    ): JsonResponse {
        $userId = self::userId($request);
        $establishmentId = $this->tenant()->requireEstablishmentId();
        // docs/17 : sans aucun droit sur les postes, 403 avant de chercher le poste.
        $this->authorizeAny($userId, Permission::KdsOperate, Permission::KdsAllStations);
        $target = $stations->find($station) ?? throw new NotFoundHttpException;

        if (! $access->canView($userId, $establishmentId, $target->id)) {
            throw new AuthorizationException('Ce poste ne vous est pas attribué.');
        }

        $active = PreparationTicket::query()
            ->where('preparation_station_id', $target->id)
            ->whereIn('status', [TicketStatus::Pending->value, TicketStatus::InPreparation->value])
            ->limit(300)
            ->get();

        $recent = PreparationTicket::query()
            ->where('preparation_station_id', $target->id)
            ->whereIn('status', [TicketStatus::Ready->value, TicketStatus::Cancelled->value])
            ->where('updated_at', '>=', CarbonImmutable::now()->subHours(self::RECENT_HOURS))
            ->orderByDesc('updated_at')
            ->limit(self::RECENT_LIMIT)
            ->get();

        $orders = Order::query()
            ->whereIn('id', array_values(array_unique([...$active->pluck('order_id')->all(), ...$recent->pluck('order_id')->all()])))
            ->with(['items', 'issues'])
            ->get()
            ->keyBy('id');
        $tableData = $tables->findMany(array_values(array_unique($orders->pluck('table_id')->all())));

        $present = function (Collection $tickets) use ($orders, $tableData): array {
            $rows = [];

            foreach ($tickets as $ticket) {
                /** @var PreparationTicket $ticket */
                $order = $orders->get($ticket->order_id);

                if ($order instanceof Order) {
                    $rows[] = OrderPresenter::forStation($ticket, $order, $tableData[$order->table_id] ?? null);
                }
            }

            return $rows;
        };

        $activeRows = $present($active);
        // R91 : urgentes d'abord, puis la plus ancienne — ordre stable.
        usort($activeRows, fn (array $a, array $b): int => [$b['order']['priority'] === 'urgent', $a['order']['submitted_at'], $a['id']]
            <=> [$a['order']['priority'] === 'urgent', $b['order']['submitted_at'], $b['id']]);

        $settings = $establishments->settings($establishmentId);

        return new JsonResponse([
            'data' => [
                'station' => $target->toArray(),
                'active' => $activeRows,
                'recent' => $present($recent),
            ],
            'meta' => [
                'server_time' => CarbonImmutable::now()->toIso8601String(),
                'can_operate' => $access->canOperate($userId, $establishmentId, $target->id),
                'late_warning_minutes' => $settings->lateWarningMinutes,
                'late_alert_minutes' => $settings->lateAlertMinutes,
            ],
        ]);
    }

    public function start(Request $request, string $establishment, string $ticket, StationAccess $access, ProgressPreparation $progress, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeTicket($request, $ticket, $access);

        return self::respond($progress->start($ticket, $userId), $ticket, $tables);
    }

    public function ready(Request $request, string $establishment, string $ticket, StationAccess $access, ProgressPreparation $progress, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeTicket($request, $ticket, $access);

        return self::respond($progress->ready($ticket, $userId), $ticket, $tables);
    }

    public function readyItem(Request $request, string $establishment, string $ticket, string $item, StationAccess $access, ProgressPreparation $progress, TableDirectory $tables): JsonResponse
    {
        $userId = $this->authorizeTicket($request, $ticket, $access);

        return self::respond($progress->ready($ticket, $userId, $item), $ticket, $tables);
    }

    private function authorizeTicket(Request $request, string $ticketId, StationAccess $access): string
    {
        $userId = self::userId($request);
        $this->authorizeAny($userId, Permission::KdsOperate, Permission::KdsAllStations);
        $stationId = ProgressPreparation::stationOf($ticketId);

        if ($stationId === null || ! $access->canOperate($userId, $this->tenant()->requireEstablishmentId(), $stationId)) {
            throw new AuthorizationException('Vous ne pouvez pas agir sur ce poste.');
        }

        return $userId;
    }

    private static function respond(Order $order, string $ticketId, TableDirectory $tables): JsonResponse
    {
        $ticket = $order->tickets->firstWhere('id', $ticketId) ?? throw new NotFoundHttpException;

        return new JsonResponse(['data' => OrderPresenter::forStation($ticket, $order, $tables->find($order->table_id))]);
    }

    private static function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
