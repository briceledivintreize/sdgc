<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Providers;

use App\Modules\Ordering\Console\FlagLateOrdersCommand;
use App\Modules\Ordering\Contracts\CustomerDataScope;
use App\Modules\Ordering\Contracts\OrderBillingSource;
use App\Modules\Ordering\Contracts\OrderLookup;
use App\Modules\Ordering\Contracts\SalesStats;
use App\Modules\Ordering\Contracts\TableOrders;
use App\Modules\Ordering\Privacy\AnonymizeOrderCustomerData;
use App\Modules\Ordering\Privacy\EraseOrderCustomerData;
use App\Modules\Ordering\Services\EloquentCustomerDataScope;
use App\Modules\Ordering\Services\EloquentOrderBillingSource;
use App\Modules\Ordering\Services\EloquentOrderLookup;
use App\Modules\Ordering\Services\EloquentSalesStats;
use App\Modules\Ordering\Services\EloquentTableOrders;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Support\Privacy\ErasureTask;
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
        $this->app->tag([EraseOrderCustomerData::class], ErasureTask::TAG);

        $this->app->bind(TableOrders::class, EloquentTableOrders::class);
        $this->app->bind(OrderBillingSource::class, EloquentOrderBillingSource::class);
        $this->app->bind(SalesStats::class, EloquentSalesStats::class);
        $this->app->bind(OrderLookup::class, EloquentOrderLookup::class);
        $this->app->bind(CustomerDataScope::class, EloquentCustomerDataScope::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([FlagLateOrdersCommand::class]);
        }

        // Anti-abus (§13.6) : envois de commande limités par session client et par IP.
        RateLimiter::for('public-orders', function (Request $request): array {
            $perMinute = (int) config('platform.rate_limits.public_orders_per_minute', 10);
            // Clé tirée du cookie de session client lui-même : le limiteur passe AVANT le
            // middleware qui résout la session (docs/18 : sinon, tout l'établissement
            // partageait la clé « none » et 10 commandes par minute au total).
            $cookie = $request->cookie(CustomerSessions::COOKIE);

            return [
                Limit::perMinute($perMinute)->by('order-session:'.hash('sha256', is_string($cookie) ? $cookie : 'none')),
                // docs/18 : plafond pour tout le Wi-Fi du lieu (adresse IP partagée).
                Limit::perMinute($perMinute * (int) config('platform.rate_limits.shared_ip_factor', 10))->by('order-ip:'.$request->ip()),
            ];
        });
    }
}
