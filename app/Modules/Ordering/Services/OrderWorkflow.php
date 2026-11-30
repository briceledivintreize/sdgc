<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Events\OrderBroadcast;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\OrderStatusHistory;
use App\Modules\Ordering\Models\PreparationTicket;
use App\Modules\Ordering\States\OrderStatus;
use App\Modules\Ordering\States\OrderStatusDeriver;
use App\Modules\Ordering\States\TicketStatus;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Events\EventJournal;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Mécanique commune aux actions sur une commande (docs/09-operations-temps-reel.md
 * R92, R100 à R102, R108). À utiliser DANS la transaction de l'action :
 *
 * 1. lock() : la commande est verrouillée (SELECT … FOR UPDATE) avant toute lecture
 *    de son état ; deux employés ne peuvent donc pas la traiter en même temps ;
 * 2. transition() / syncDerivedStatus() / timeline() : changements et fil ;
 * 3. commit() : version, journal d'événements, diffusion après validation.
 */
final readonly class OrderWorkflow
{
    public function __construct(private EventJournal $journal) {}

    public function lock(string $orderId): Order
    {
        $order = Str::isUuid($orderId) ? Order::query()->lockForUpdate()->find($orderId) : null;

        if ($order === null) {
            throw new NotFoundHttpException;
        }

        $order->load(['items', 'tickets']);

        return $order;
    }

    public function transition(Order $order, OrderStatus $to, Actor $actor, ?string $reason = null): void
    {
        $from = $order->status;

        if (! $from->canTransitionTo($to)) {
            throw self::invalidTransition($order);
        }

        $now = now();
        $order->status = $to;

        match ($to) {
            OrderStatus::Accepted => $order->accepted_at ??= $now,
            OrderStatus::Ready => $order->ready_at = $now,
            OrderStatus::Delivered => $order->delivered_at = $now,
            OrderStatus::Rejected, OrderStatus::Cancelled => $order->cancelled_at = $now,
            default => null,
        };

        $this->timeline($order, 'status_changed', $from, $to, $actor, $reason);
    }

    /** Statut global déduit des lignes (R80, R95), appliqué s'il change. */
    public function syncDerivedStatus(Order $order, Actor $actor): void
    {
        $derived = OrderStatusDeriver::derive(array_values($order->items->map(fn (OrderItem $i) => $i->status)->all()));

        if ($derived !== null && $derived !== $order->status) {
            $this->transition($order, $derived, $actor);
        }
    }

    /** Statut d'un ticket recalculé depuis ses lignes (R93). */
    public function syncTicket(Order $order, PreparationTicket $ticket): void
    {
        $items = $order->items->where('preparation_ticket_id', $ticket->id);
        $status = TicketStatus::fromItems(array_values($items->map(fn (OrderItem $i) => $i->status)->all()));

        if ($status === $ticket->status) {
            return;
        }

        $now = now();
        $ticket->status = $status;

        match ($status) {
            TicketStatus::InPreparation => $ticket->started_at ??= $now,
            TicketStatus::Ready => $ticket->ready_at = $now,
            TicketStatus::Cancelled => $ticket->cancelled_at = $now,
            TicketStatus::Pending => null,
        };

        $ticket->save();
    }

    /**
     * Fil de la commande (R81, R108), en ajout seul.
     *
     * @param  array<string, mixed>|null  $details
     */
    public function timeline(
        Order $order,
        string $kind,
        OrderStatus $from,
        OrderStatus $to,
        Actor $actor,
        ?string $reason = null,
        ?array $details = null,
    ): void {
        OrderStatusHistory::query()->create([
            'establishment_id' => $order->establishment_id,
            'order_id' => $order->id,
            'kind' => $kind,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'actor_type' => $actor->type,
            'changed_by' => $actor->userId,
            'reason' => $reason,
            'details' => $details,
            'created_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * Enregistre la commande (version + 1), écrit le journal d'événements dans la
     * transaction, puis programme la diffusion pour après sa validation.
     *
     * @param  string  $journalEvent  type d'événement du journal, ex. « OrderAccepted »
     * @param  string  $broadcastAs  nom diffusé (§15.3), ex. « OrderStatusChanged »
     * @param  bool  $customerVisible  le suivi du client est concerné (statut ou lignes)
     * @param  array<string, mixed>  $payload  données du journal (jamais diffusées)
     */
    public function commit(Order $order, string $journalEvent, string $broadcastAs, bool $customerVisible, array $payload = []): void
    {
        $order->version++;
        $order->save();

        $this->journal->record(
            $order->organization_id,
            $order->establishment_id,
            'order',
            $order->id,
            $journalEvent,
            ['status' => $order->status->value, 'version' => $order->version, ...$payload],
            "order:{$order->id}:v{$order->version}",
        );

        self::broadcast($order, $broadcastAs, $customerVisible);
    }

    /** Diffusion après validation vers le tableau, les postes concernés et, si besoin, le suivi client. */
    public static function broadcast(Order $order, string $name, bool $customerVisible): void
    {
        // Phase 6 : la salle suit aussi chaque commande (écran Service, plan de salle).
        $channels = [Channels::orders($order->establishment_id), Channels::floor($order->establishment_id)];

        foreach ($order->tickets as $ticket) {
            if ($ticket->preparation_station_id !== null) {
                $channels[] = Channels::station($order->establishment_id, $ticket->preparation_station_id);
            }
        }

        Realtime::afterCommit(new OrderBroadcast($name, array_values(array_unique($channels)), [
            'order_id' => $order->id,
            'status' => $order->status->value,
            'version' => $order->version,
        ]));

        if ($customerVisible) {
            // R100 : le canal du client ne reçoit que le statut et la version.
            Realtime::afterCommit(new OrderBroadcast('OrderStatusChanged', [Channels::tracking($order->id)], [
                'status' => $order->status->value,
                'version' => $order->version,
            ]));
        }
    }

    public static function invalidTransition(Order $order): BusinessRuleViolation
    {
        return new BusinessRuleViolation(
            'order_transition_invalid',
            'Cette action n’est plus possible : la commande a changé entre-temps.',
            409,
            ['status' => $order->status->value, 'version' => $order->version],
        );
    }
}
