<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Providers;

use App\Modules\Ordering\Console\FlagLateOrdersCommand;
use App\Modules\Ordering\Contracts\OrderBillingSource;
use App\Modules\Ordering\Contracts\OrderLookup;
use App\Modules\Ordering\Contracts\SalesStats;
use App\Modules\Ordering\Contracts\TableOrders;
use App\Modules\Ordering\Privacy\AnonymizeOrderCustomerData;
use App\Modules\Ordering\Services\EloquentOrderBillingSource;
use App\Modules\Ordering\Services\EloquentOrderLookup;
use App\Modules\Ordering\Services\EloquentSalesStats;
use App\Modules\Ordering\Services\EloquentTableOrders;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\QrAccess\Data\CustomerSessionData;
use App\Support\Privacy\RetentionTask;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class OrderingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // docs/15 R188 : ce module efface lui-même ses données personnelles échues.
        $this->app->tag([AnonymizeOrderCustomerData::class], RetentionTask::TAG);

        $this->app->bind(TableOrders::class, EloquentTableOrders::class);
        $this->app->bind(OrderBillingSource::class, EloquentOrderBillingSource::class);
        $this->app->bind(SalesStats::class, EloquentSalesStats::class);
        $this->app->bind(OrderLookup::class, EloquentOrderLookup::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([FlagLateOrdersCommand::class]);
        }

        // Anti-abus (§13.6) : envois de commande limités par session client et par IP.
        RateLimiter::for('public-orders', function (Request $request): array {
            $perMinute = (int) config('platform.rate_limits.public_orders_per_minute', 10);
            $session = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);

            return [
                Limit::perMinute($perMinute)->by('order-session:'.($session instanceof CustomerSessionData ? $session->id : 'none')),
                Limit::perMinute($perMinute * 3)->by('order-ip:'.$request->ip()),
            ];
        });
    }
}
