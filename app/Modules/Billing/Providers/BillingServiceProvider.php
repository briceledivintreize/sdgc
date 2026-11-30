<?php

declare(strict_types=1);

namespace App\Modules\Billing\Providers;

use App\Modules\Billing\Actions\ManageInvoice;
use App\Modules\Billing\Contracts\BalanceWriteOff;
use App\Modules\Billing\Contracts\CollectionStats;
use App\Modules\Billing\Contracts\OrderSettlement;
use App\Modules\Billing\Contracts\SessionBalances;
use App\Modules\Billing\Services\BillingQueries;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CollectionStats::class, BillingQueries::class);
        $this->app->bind(OrderSettlement::class, BillingQueries::class);
        $this->app->bind(SessionBalances::class, BillingQueries::class);
        $this->app->bind(BalanceWriteOff::class, ManageInvoice::class);
    }
}
