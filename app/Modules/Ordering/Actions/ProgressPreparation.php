<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\Messaging\Contracts\Notifier;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\PreparationTicket;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Modules\Ordering\States\OrderItemStatus;
use App\Modules\Ordering\States\OrderStatus;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Avancement au poste (cahier §7.4 ; R93 à R96) : commencer un ticket, marquer une
 * ligne ou un ticket entier prêt. Le statut global est déduit des lignes : le bar
 * peut terminer avant la cuisine (scénario 4).
 *
 * Ces actions sont idempotentes : répéter « Commencer » ou « Prêt » (double appui,
 * nouvel essai après une coupure) ne change rien et ne produit pas d'erreur.
 * L'accès au poste est vérifié par l'appelant (R97).
 */
final readonly class ProgressPreparation
{
    /** Phase 6 : la préparation continue après le service des premières lignes (scénario 5). */
    private const PROGRESS_STATUSES = [OrderStatus::Accepted, OrderStatus::InPreparation, OrderStatus::PartiallyReady, OrderStatus::PartiallyDelivered];

    public function __construct(
        private OrderWorkflow $workflow,
        private Notifier $notifier,
        private TableSessions $tableSessions,
    ) {}

    /** Poste d'un ticket de l'établissement du contexte, pour vérifier l'accès avant d'agir. */
    public static function stationOf(string $ticketId): ?string
    {
        $ticket = Str::isUuid($ticketId) ? PreparationTicket::query()->find($ticketId) : null;

        return $ticket === null ? throw new NotFoundHttpException : $ticket->preparation_station_id;
    }

    public function start(string $ticketId, string $userId): Order
    {
        return $this->apply($ticketId, $userId, null, OrderItemStatus::InPreparation);
    }

    public function ready(string $ticketId, string $userId, ?string $itemId = null): Order
    {
        return $this->apply($ticketId, $userId, $itemId, OrderItemStatus::Ready);
    }

    private function apply(string $ticketId, string $userId, ?string $itemId, OrderItemStatus $target): Order
    {
        return DB::transaction(function () use ($ticketId, $userId, $itemId, $target): Order {
            $orderId = PreparationTicket::query()->whereKey($ticketId)->value('order_id');
            $order = $this->workflow->lock(is_string($orderId) ? $orderId : '');
            $ticket = $order->tickets->firstWhere('id', $ticketId) ?? throw new NotFoundHttpException;

            if ($order->status === OrderStatus::OnHold) {
                throw new BusinessRuleViolation(
                    'order_on_hold',
                    'Cette commande est en attente : reprenez-la avant de continuer la préparation.',
                    409,
                    ['status' => $order->status->value],
                );
            }

            $items = $order->items->where('preparation_ticket_id', $ticket->id);

            if ($itemId !== null) {
                $item = $items->firstWhere('id', $itemId) ?? throw new NotFoundHttpException;

                if ($item->status === OrderItemStatus::Cancelled) {
                    throw new BusinessRuleViolation('item_cancelled', 'Cette ligne a été annulée.', 409);
                }

                $items = collect([$item]);
            }

            /** @var list<OrderItem> $changing */
            $changing = array_values($items->filter(fn (OrderItem $i): bool => $i->status->canTransitionTo($target))->all());

            if ($changing === []) {
                return $order;
            }

            if (! in_array($order->status, self::PROGRESS_STATUSES, true)) {
                throw OrderWorkflow::invalidTransition($order);
            }

            $now = now();

            foreach ($changing as $item) {
                $item->status = $target;
                $item->started_at ??= $now;

                if ($target === OrderItemStatus::Ready) {
                    $item->ready_at = $now;
                }

                $item->save();
            }

            $actor = Actor::staff($userId);
            $this->workflow->syncTicket($order, $ticket);
            $this->workflow->syncDerivedStatus($order, $actor);
            $this->workflow->commit(
                $order,
                $target === OrderItemStatus::Ready ? 'OrderItemsReady' : 'PreparationStarted',
                'OrderItemStatusChanged',
                true,
                ['by' => $userId, 'ticket_id' => $ticket->id, 'item_ids' => array_map(fn (OrderItem $i): string => $i->id, $changing)],
            );

            if ($target === OrderItemStatus::Ready) {
                $this->notifyReady($order);
            }

            return $order;
        });
    }

    /**
     * R124 : lignes prêtes à servir. Le serveur affecté ; à défaut, le responsable de
     * la session de table ; à défaut, tout le personnel de salle.
     */
    private function notifyReady(Order $order): void
    {
        $order->loadMissing('activeAssignment');
        $payload = [...ServeOrder::summary($order), 'status' => $order->status->value];
        $target = $order->activeAssignment->assigned_user_id ?? $this->tableSessions->responsibleUserId($order->table_session_id);

        if ($target !== null) {
            $this->notifier->notifyUsers($order->organization_id, $order->establishment_id, [$target], 'order_ready', $payload);

            return;
        }

        $this->notifier->notifyHolders($order->organization_id, $order->establishment_id, Permission::DeliveryConfirm, 'order_ready', $payload);
    }
}
