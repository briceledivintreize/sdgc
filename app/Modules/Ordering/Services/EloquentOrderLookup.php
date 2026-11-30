<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Contracts\OrderLookup;
use App\Modules\Ordering\Data\OrderRef;
use App\Modules\Ordering\Models\Order;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

final readonly class EloquentOrderLookup implements OrderLookup
{
    public function __construct(private TenantContext $tenant) {}

    public function byTrackingToken(string $trackingToken): ?OrderRef
    {
        if (! SecretToken::isWellFormed($trackingToken)) {
            return null;
        }

        // Recherche hors contexte : le jeton secret (hash unique) désigne la commande.
        $order = $this->tenant->withoutScope(fn (): ?Order => Order::query()
            ->where('public_tracking_token_hash', SecretToken::hash($trackingToken))
            ->first());

        if ($order === null) {
            return null;
        }

        $this->tenant->set($order->organization_id, $order->establishment_id);

        return self::data($order);
    }

    public function find(array $orderIds): array
    {
        $result = [];

        foreach (Order::query()->whereIn('id', array_values(array_filter($orderIds, Str::isUuid(...))))->get() as $order) {
            $result[$order->id] = self::data($order);
        }

        return $result;
    }

    private static function data(Order $order): OrderRef
    {
        $finished = in_array($order->status->value, ['delivered', 'closed', 'rejected', 'cancelled'], true)
            ? ($order->completed_at ?? $order->delivered_at ?? $order->cancelled_at ?? $order->updated_at)
            : null;

        return new OrderRef(
            id: $order->id,
            organizationId: $order->organization_id,
            establishmentId: $order->establishment_id,
            number: $order->displayNumber(),
            status: $order->status->value,
            tableId: $order->table_id,
            customerSessionId: $order->customer_session_id,
            finishedAt: $finished?->toIso8601String(),
        );
    }
}
