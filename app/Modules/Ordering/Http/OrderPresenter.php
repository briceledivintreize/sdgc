<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Http;

use App\Modules\FloorManagement\Data\TableData;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\OrderStatusHistory;
use App\Support\Money\Money;

/**
 * Représentations JSON d'une commande. La vue client n'expose ni identifiants
 * internes ni données personnelles d'autres clients ; la vue personnel ajoute
 * les coordonnées et l'historique (orders.view).
 */
final class OrderPresenter
{
    /** @return array<string, mixed> */
    public static function forCustomer(Order $order, ?TableData $table): array
    {
        return [
            'number' => $order->displayNumber(),
            'status' => $order->status->value,
            'table' => $table?->displayName,
            'items' => $order->items->map(fn (OrderItem $item): array => self::item($item, $order->currency))->values()->all(),
            ...self::amounts($order),
            'customer_note' => $order->customer_note,
            'is_test' => $order->is_test,
            'submitted_at' => $order->submitted_at->toIso8601String(),
            'tracking_token' => $order->trackingToken(),
        ];
    }

    /** @return array<string, mixed> */
    public static function forStaffList(Order $order, ?TableData $table): array
    {
        return [
            'id' => $order->id,
            'number' => $order->displayNumber(),
            'business_date' => $order->business_date->toDateString(),
            'status' => $order->status->value,
            'table' => $table === null ? null : ['id' => $table->id, 'name' => $table->displayName, 'area' => $table->areaName],
            'items_count' => (int) $order->items->sum('quantity'),
            'total' => self::money($order->total, $order->currency),
            'customer_name' => $order->customer_name,
            'is_test' => $order->is_test,
            'submitted_at' => $order->submitted_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function forStaff(Order $order, ?TableData $table): array
    {
        return [
            ...self::forStaffList($order, $table),
            'table_session_id' => $order->table_session_id,
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                ...self::item($item, $order->currency),
                'tax_rate_basis_points' => $item->tax_rate_basis_points,
                'preparation_station_id' => $item->preparation_station_id,
            ])->values()->all(),
            ...self::amounts($order),
            'customer_phone' => $order->customer_phone,
            'customer_note' => $order->customer_note,
            'catalog_version' => $order->catalog_version,
            'history' => $order->history->map(fn (OrderStatusHistory $h): array => [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'actor_type' => $h->actor_type,
                'changed_by' => $h->changed_by,
                'reason' => $h->reason,
                'created_at' => $h->created_at->toIso8601String(),
            ])->values()->all(),
        ];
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
