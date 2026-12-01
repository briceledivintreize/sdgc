<?php

declare(strict_types=1);

namespace App\Modules\Billing\Privacy;

use App\Support\Privacy\ErasureScope;
use App\Support\Privacy\ErasureTask;
use Illuminate\Support\Facades\DB;

/** R197 : nom du payeur des paiements des additions qui contiennent ces commandes. */
final readonly class ErasePayerLabels implements ErasureTask
{
    public function name(): string
    {
        return 'payments';
    }

    public function erase(ErasureScope $scope): int
    {
        if ($scope->orderIds === []) {
            return 0;
        }

        return DB::table('payments')->whereNotNull('payer_label')->whereIn(
            'invoice_id',
            DB::table('invoice_orders')->whereIn('order_id', $scope->orderIds)->select('invoice_id'),
        )->update(['payer_label' => null]);
    }
}
