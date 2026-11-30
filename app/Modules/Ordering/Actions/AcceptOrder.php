<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\Catalog\Contracts\StationDirectory;
use App\Modules\Catalog\Data\StationData;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\PreparationTicket;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Modules\Ordering\States\OrderItemStatus;
use App\Modules\Ordering\States\OrderStatus;
use App\Modules\Ordering\States\TicketStatus;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Acceptation d'une commande reçue (cahier §7.2, §7.4 ; R86, R92) : un ticket de
 * préparation par poste (scénario 3), la commande du client restant une seule commande.
 */
final readonly class AcceptOrder
{
    public function __construct(
        private OrderWorkflow $workflow,
        private StationDirectory $stations,
    ) {}

    public function __invoke(string $orderId, string $userId): Order
    {
        return DB::transaction(function () use ($orderId, $userId): Order {
            $order = $this->workflow->lock($orderId);

            if ($order->status !== OrderStatus::Submitted) {
                throw OrderWorkflow::invalidTransition($order);
            }

            $this->workflow->transition($order, OrderStatus::Accepted, Actor::staff($userId));
            $ticketIds = $this->createTickets($order);
            $order->load('tickets');

            $this->workflow->commit($order, 'OrderAccepted', 'OrderAccepted', true, [
                'accepted_by' => $userId,
                'ticket_ids' => $ticketIds,
            ]);

            return $order;
        });
    }

    /** @return list<string> */
    private function createTickets(Order $order): array
    {
        $default = $this->stations->defaultStation();
        /** @var array<string, array{station: StationData, items: list<OrderItem>}> $groups */
        $groups = [];

        foreach ($order->items as $item) {
            if ($item->status === OrderItemStatus::Cancelled) {
                continue;
            }

            $station = $item->preparation_station_id === null ? null : $this->stations->find($item->preparation_station_id);

            // R86 : poste disparu ou désactivé, donc poste par défaut.
            if ($station === null || ! $station->isActive) {
                $station = $default;
            }

            if ($station === null) {
                throw new BusinessRuleViolation(
                    'no_preparation_station',
                    'Aucun poste de préparation actif : créez ou réactivez un poste avant d’accepter la commande.',
                    409,
                );
            }

            $groups[$station->id] ??= ['station' => $station, 'items' => []];
            $groups[$station->id]['items'][] = $item;
        }

        $ids = [];

        foreach ($groups as $group) {
            $ticket = PreparationTicket::query()->create([
                'establishment_id' => $order->establishment_id,
                'order_id' => $order->id,
                'preparation_station_id' => $group['station']->id,
                'station_name_snapshot' => $group['station']->name,
                'status' => TicketStatus::Pending,
            ]);
            $ids[] = $ticket->id;

            foreach ($group['items'] as $item) {
                $item->preparation_station_id = $group['station']->id;
                $item->preparation_ticket_id = $ticket->id;
                $item->save();
            }
        }

        return $ids;
    }
}
