<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Providers;

use App\Modules\FloorManagement\Events\TableSessionClosed;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\QrAccess\Http\Middleware\RequireCustomerSession;
use App\Modules\QrAccess\Listeners\EndCustomerSessionsOnTableClose;
use App\Modules\QrAccess\Privacy\PurgeCustomerSessions;
use App\Modules\QrAccess\Services\EloquentCustomerSessions;
use App\Support\Privacy\RetentionTask;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class QrAccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // docs/15 R188 : ce module efface lui-même ses données personnelles échues.
        $this->app->tag([PurgeCustomerSessions::class], RetentionTask::TAG);

        $this->app->bind(CustomerSessions::class, EloquentCustomerSessions::class);
    }

    public function boot(Router $router): void
    {
        Event::listen(TableSessionClosed::class, EndCustomerSessionsOnTableClose::class);
        $router->aliasMiddleware('customer.session', RequireCustomerSession::class);
    }
}
