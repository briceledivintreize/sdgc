<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Privacy;

use App\Support\Privacy\ErasureScope;
use App\Support\Privacy\ErasureTask;
use Illuminate\Support\Facades\DB;

/** R197 : nom, téléphone et remarques des commandes du périmètre, et remarques de leurs articles. */
final readonly class EraseOrderCustomerData implements ErasureTask
{
    public function name(): string
    {
        return 'orders';
    }

    public function erase(ErasureScope $scope): int
    {
        if ($scope->orderIds === []) {
            return 0;
        }

        return DB::table('orders')->whereIn('id', $scope->orderIds)
            ->update(['customer_name' => null, 'customer_phone' => null, 'customer_note' => null])
            + DB::table('order_items')->whereIn('order_id', $scope->orderIds)->whereNotNull('note')->update(['note' => null]);
    }
}
