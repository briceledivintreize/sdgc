<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Contracts\CustomerDataScope;
use App\Modules\Ordering\Models\Order;
use App\Support\Collections\Ids;
use App\Support\Privacy\ErasureScope;
use Illuminate\Support\Str;

/** Les requêtes passent par le modèle : elles restent dans l'établissement du contexte. */
final readonly class EloquentCustomerDataScope implements CustomerDataScope
{
    public function forOrder(string $orderId, bool $samePhone): ?ErasureScope
    {
        $order = Str::isUuid($orderId) ? Order::query()->find($orderId) : null;

        if ($order === null) {
            return null;
        }

        $orders = $samePhone && $order->customer_phone !== null
            ? Order::query()->where('customer_phone', $order->customer_phone)->get(['id', 'customer_session_id'])
            : collect([$order]);

        return new ErasureScope(
            Ids::of($orders->pluck('id')),
            Ids::of($orders->pluck('customer_session_id')),
        );
    }
}
