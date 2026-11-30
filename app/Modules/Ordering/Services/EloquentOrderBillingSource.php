<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Contracts\OrderBillingSource;
use App\Modules\Ordering\Data\BillableOrder;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\States\OrderStatus;
use Illuminate\Support\Str;

final readonly class EloquentOrderBillingSource implements OrderBillingSource
{
    public function __construct(private OrderWorkflow $workflow) {}

    public function billableForSession(string $tableSessionId): array
    {
        if (! Str::isUuid($tableSessionId)) {
            return [];
        }

        return array_values(array_filter(
            array_map(self::data(...), Order::query()->where('table_session_id', $tableSessionId)->orderBy('submitted_at')->get()->all()),
            fn (BillableOrder $o): bool => $o->isBillable(),
        ));
    }

    public function find(array $orderIds): array
    {
        $result = [];

        foreach (Order::query()->whereIn('id', array_values(array_filter($orderIds, Str::isUuid(...))))->get() as $order) {
            $result[$order->id] = self::data($order);
        }

        return $result;
    }

    public function closeDeliveredOrders(array $orderIds, string $actorUserId): void
    {
        foreach ($orderIds as $orderId) {
            $order = $this->workflow->lock($orderId);

            if ($order->status !== OrderStatus::Delivered) {
                continue;
            }

            $this->workflow->transition($order, OrderStatus::Closed, Actor::staff($actorUserId));
            $order->completed_at = now();
            $this->workflow->commit($order, 'OrderClosed', 'OrderStatusChanged', true, ['by' => $actorUserId]);
        }
    }

    private static function data(Order $order): BillableOrder
    {
        return new BillableOrder(
            id: $order->id,
            number: $order->displayNumber(),
            tableId: $order->table_id,
            tableSessionId: $order->table_session_id,
            status: $order->status->value,
            isTest: $order->is_test,
            subtotal: $order->subtotal,
            taxTotal: $order->tax_total,
            discountTotal: $order->discount_total,
            total: $order->total,
            currency: $order->currency,
            submittedAt: $order->submitted_at->toIso8601String(),
        );
    }
}
