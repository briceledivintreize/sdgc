<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Http;

use App\Modules\FloorManagement\Data\TableData;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderIssue;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\OrderStatusHistory;
use App\Modules\Ordering\Models\PreparationTicket;
use App\Modules\Ordering\States\OrderItemStatus;
use App\Modules\Ordering\States\OrderStatus;
use App\Support\Money\Money;
use App\Support\Realtime\Channels;

/**
 * Représentations JSON d'une commande. La vue client n'expose ni identifiants
 * internes du personnel ni données personnelles d'autres clients ; la vue personnel
 * ajoute les coordonnées, les tickets et le fil de la commande (orders.view).
 *
 * Relations attendues : items et tickets (vues personnel), items et history (vue client),
 * plus history pour le détail personnel.
 */
final class OrderPresenter
{
    /** @return array<string, mixed> */
    public static function forCustomer(Order $order, ?TableData $table): array
    {
        return [
            'number' => $order->displayNumber(),
            'status' => $order->status->value,
            // R107 : motif de refus ou d'annulation, signalé comme visible au personnel.
            'status_reason' => self::statusReason($order),
            'table' => $table?->displayName,
            'items' => $order->items->map(fn (OrderItem $item): array => self::item($item, $order->currency))->values()->all(),
            ...self::amounts($order),
            'customer_note' => $order->customer_note,
            'is_test' => $order->is_test,
            'submitted_at' => $order->submitted_at->toIso8601String(),
            'tracking_token' => $order->trackingToken(),
            'version' => $order->version,
            'realtime_channel' => Channels::tracking($order->id),
        ];
    }

    /**
     * @param  array<string, string>  $stationNames  poste => nom, pour les commandes pas encore acceptées
     * @param  array<string, string>  $userNames  membre => nom (serveur affecté, auteurs)
     * @return array<string, mixed>
     */
    public static function forStaffList(Order $order, ?TableData $table, array $stationNames = [], array $userNames = []): array
    {
        return [
            'id' => $order->id,
            'number' => $order->displayNumber(),
            'business_date' => $order->business_date->toDateString(),
            'status' => $order->status->value,
            'priority' => $order->priority === Order::PRIORITY_URGENT ? 'urgent' : 'normal',
            'late' => $order->lateLevel(),
            'version' => $order->version,
            'table' => $table === null ? null : ['id' => $table->id, 'name' => $table->displayName, 'area' => $table->areaName, 'area_id' => $table->areaId],
            'items_count' => (int) $order->items->filter(fn (OrderItem $i): bool => $i->status !== OrderItemStatus::Cancelled)->sum('quantity'),
            'total' => self::money($order->total, $order->currency),
            'customer_name' => $order->customer_name,
            'customer_note' => $order->customer_note,
            'has_item_notes' => $order->items->contains(fn (OrderItem $i): bool => $i->note !== null && $i->note !== ''),
            // §7.3 : postes concernés, dès la réception (avant acceptation : postes des produits).
            'stations' => self::stationNames($order, $stationNames),
            'tickets' => $order->tickets->map(fn (PreparationTicket $t): array => [
                'id' => $t->id,
                'station_id' => $t->preparation_station_id,
                'station_name' => $t->station_name_snapshot,
                'status' => $t->status->value,
            ])->values()->all(),
            // §7.3 : serveur assigné si disponible (R111).
            'assignment' => self::assignment($order, $userNames),
            'open_issues' => $order->relationLoaded('issues') ? $order->issues->where('status', 'open')->count() : 0,
            'is_test' => $order->is_test,
            'submitted_at' => $order->submitted_at->toIso8601String(),
            'accepted_at' => $order->accepted_at?->toIso8601String(),
            'ready_at' => $order->ready_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, string>  $actorNames  identifiant => nom, pour le fil
     * @param  array<string, string>  $stationNames  poste => nom
     * @return array<string, mixed>
     */
    public static function forStaff(Order $order, ?TableData $table, array $actorNames = [], array $stationNames = []): array
    {
        return [
            ...self::forStaffList($order, $table, $stationNames, $actorNames),
            'issues' => self::issues($order, $actorNames, false),
            'table_session_id' => $order->table_session_id,
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                ...self::item($item, $order->currency),
                'tax_rate_basis_points' => $item->tax_rate_basis_points,
                'preparation_station_id' => $item->preparation_station_id,
                'preparation_ticket_id' => $item->preparation_ticket_id,
                'cancelled_reason' => $item->cancelled_reason,
            ])->values()->all(),
            ...self::amounts($order),
            'customer_phone' => $order->customer_phone,
            'catalog_version' => $order->catalog_version,
            'history' => $order->history->map(fn (OrderStatusHistory $h): array => [
                'kind' => $h->kind,
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'actor_type' => $h->actor_type,
                'changed_by' => $h->changed_by,
                'actor_name' => $h->changed_by === null ? null : ($actorNames[$h->changed_by] ?? null),
                'reason' => $h->reason,
                'details' => $h->details,
                'created_at' => $h->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Ticket vu par un poste (R93, §7.4) : lignes du poste uniquement, notes en évidence.
     *
     * @return array<string, mixed>
     */
    public static function forStation(PreparationTicket $ticket, Order $order, ?TableData $table): array
    {
        return [
            'id' => $ticket->id,
            'status' => $ticket->status->value,
            'station_id' => $ticket->preparation_station_id,
            'station_name' => $ticket->station_name_snapshot,
            'created_at' => $ticket->created_at->toIso8601String(),
            'started_at' => $ticket->started_at?->toIso8601String(),
            'ready_at' => $ticket->ready_at?->toIso8601String(),
            'cancelled_at' => $ticket->cancelled_at?->toIso8601String(),
            'order' => [
                'id' => $order->id,
                'number' => $order->displayNumber(),
                'status' => $order->status->value,
                'priority' => $order->priority === Order::PRIORITY_URGENT ? 'urgent' : 'normal',
                'late' => $order->lateLevel(),
                'version' => $order->version,
                'table' => $table === null ? null : ['id' => $table->id, 'name' => $table->displayName, 'area' => $table->areaName, 'area_id' => $table->areaId],
                'customer_note' => $order->customer_note,
                'is_test' => $order->is_test,
                'submitted_at' => $order->submitted_at->toIso8601String(),
            ],
            'items' => $order->items->where('preparation_ticket_id', $ticket->id)->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'name' => $item->product_name_snapshot,
                'quantity' => $item->quantity,
                'options' => array_map(fn (array $o): array => ['group' => $o['group'], 'name' => $o['name']], $item->options_snapshot),
                'note' => $item->note,
                'status' => $item->status->value,
            ])->values()->all(),
            'issues' => array_values(array_filter(
                self::issues($order, [], true),
                fn (array $i): bool => $i['item_id'] === null || $order->items->firstWhere('id', $i['item_id'])?->preparation_ticket_id === $ticket->id,
            )),
        ];
    }

    /**
     * Commande vue par la salle (écran Service, R109) : lignes prêtes à servir, lignes
     * encore en préparation, serveur affecté, signalements ouverts.
     *
     * @param  array<string, string>  $userNames
     * @return array<string, mixed>
     */
    public static function forService(Order $order, ?TableData $table, array $userNames = []): array
    {
        $line = fn (OrderItem $item): array => [
            'id' => $item->id,
            'name' => $item->product_name_snapshot,
            'quantity' => $item->quantity,
            'options' => array_map(fn (array $o): array => ['group' => $o['group'], 'name' => $o['name']], $item->options_snapshot),
            'note' => $item->note,
            'status' => $item->status->value,
            'station_name' => $order->tickets->firstWhere('id', $item->preparation_ticket_id)?->station_name_snapshot,
            'ready_at' => $item->ready_at?->toIso8601String(),
            'delivered_at' => $item->delivered_at?->toIso8601String(),
        ];
        $ready = $order->items->filter(fn (OrderItem $i): bool => $i->status === OrderItemStatus::Ready);
        $readySince = $ready->map(fn (OrderItem $i): ?string => $i->ready_at?->toIso8601String())->filter()->sort()->first();

        return [
            'id' => $order->id,
            'number' => $order->displayNumber(),
            'status' => $order->status->value,
            'priority' => $order->priority === Order::PRIORITY_URGENT ? 'urgent' : 'normal',
            'version' => $order->version,
            'table' => $table === null ? null : ['id' => $table->id, 'name' => $table->displayName, 'area' => $table->areaName, 'area_id' => $table->areaId],
            'customer_name' => $order->customer_name,
            'customer_note' => $order->customer_note,
            'is_test' => $order->is_test,
            'submitted_at' => $order->submitted_at->toIso8601String(),
            'ready_since' => $readySince,
            'delivered_at' => $order->delivered_at?->toIso8601String(),
            'ready_items' => array_values($ready->map($line)->all()),
            'other_items' => array_values($order->items->filter(fn (OrderItem $i): bool => $i->status !== OrderItemStatus::Ready)->map($line)->all()),
            'assignment' => self::assignment($order, $userNames),
            'issues' => self::issues($order, $userNames, true),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array{user_id: string|null, name: string|null, status: string, picked_up_at: string|null}|null
     */
    private static function assignment(Order $order, array $names): ?array
    {
        if (! $order->relationLoaded('activeAssignment') || $order->activeAssignment === null) {
            return null;
        }

        $a = $order->activeAssignment;

        return [
            'user_id' => $a->assigned_user_id,
            'name' => $a->assigned_user_id === null ? null : ($names[$a->assigned_user_id] ?? null),
            'status' => $a->status,
            'picked_up_at' => $a->picked_up_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return list<array<string, mixed>>
     */
    private static function issues(Order $order, array $names, bool $openOnly): array
    {
        if (! $order->relationLoaded('issues')) {
            return [];
        }

        return array_values($order->issues
            ->filter(fn (OrderIssue $i): bool => ! $openOnly || $i->status === 'open')
            ->map(fn (OrderIssue $i): array => [
                'id' => $i->id,
                'kind' => $i->kind,
                'note' => $i->note,
                'status' => $i->status,
                'item_id' => $i->order_item_id,
                'item_name' => $i->order_item_id === null ? null : $order->items->firstWhere('id', $i->order_item_id)?->product_name_snapshot,
                'reported_by' => $i->reported_by === null ? null : ($names[$i->reported_by] ?? null),
                'resolved_by' => $i->resolved_by === null ? null : ($names[$i->resolved_by] ?? null),
                'resolution_note' => $i->resolution_note,
                'created_at' => $i->created_at->toIso8601String(),
                'resolved_at' => $i->resolved_at?->toIso8601String(),
            ])->all());
    }

    /**
     * Membres à nommer pour une liste de commandes : serveurs affectés, auteurs de signalements.
     *
     * @param  iterable<Order>  $orders
     * @return list<string>
     */
    public static function userIdsOf(iterable $orders): array
    {
        $ids = [];

        foreach ($orders as $order) {
            if ($order->relationLoaded('activeAssignment') && $order->activeAssignment?->assigned_user_id !== null) {
                $ids[] = $order->activeAssignment->assigned_user_id;
            }

            if ($order->relationLoaded('issues')) {
                foreach ($order->issues as $issue) {
                    array_push($ids, ...array_filter([$issue->reported_by, $issue->resolved_by], 'is_string'));
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array<string, mixed> */
    private static function item(OrderItem $item, string $currency): array
    {
        return [
            'name' => $item->product_name_snapshot,
            'quantity' => $item->quantity,
            'unit_price' => self::money($item->unit_price_snapshot, $currency),
            'options' => array_map(fn (array $o): array => [
                'group' => $o['group'],
                'name' => $o['name'],
                'price_delta' => self::money($o['price_delta'], $currency),
            ], $item->options_snapshot),
            'note' => $item->note,
            'line_total' => self::money($item->line_total, $currency),
            'line_tax' => self::money($item->line_tax, $currency),
            'status' => $item->status->value,
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return list<string>
     */
    private static function stationNames(Order $order, array $names): array
    {
        if ($order->tickets->isNotEmpty()) {
            return array_values(array_unique($order->tickets->pluck('station_name_snapshot')->map(fn (mixed $n): string => (string) $n)->all()));
        }

        $result = [];

        foreach ($order->items as $item) {
            $name = $item->preparation_station_id === null ? null : ($names[$item->preparation_station_id] ?? null);

            if ($name !== null && $item->status !== OrderItemStatus::Cancelled && ! in_array($name, $result, true)) {
                $result[] = $name;
            }
        }

        return $result;
    }

    private static function statusReason(Order $order): ?string
    {
        if (! in_array($order->status, [OrderStatus::Rejected, OrderStatus::Cancelled], true)) {
            return null;
        }

        $entry = $order->history
            ->filter(fn (OrderStatusHistory $h): bool => $h->kind === 'status_changed' && $h->to_status === $order->status->value)
            ->last();

        return $entry?->reason;
    }

    /** @return array<string, mixed> */
    private static function amounts(Order $order): array
    {
        return [
            'subtotal' => self::money($order->subtotal, $order->currency),
            'tax_total' => self::money($order->tax_total, $order->currency),
            'discount_total' => self::money($order->discount_total, $order->currency),
            'fees_total' => self::money($order->fees_total, $order->currency),
            'total' => self::money($order->total, $order->currency),
            'currency' => $order->currency,
            'prices_include_tax' => $order->prices_include_tax,
        ];
    }

    /** @return array{amount: int, currency: string, decimal: string} */
    private static function money(int $amount, string $currency): array
    {
        return Money::of($amount, $currency)->toApi();
    }
}
