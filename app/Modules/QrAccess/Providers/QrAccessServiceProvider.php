<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Providers;

use App\Modules\FloorManagement\Events\TableSessionClosed;
use App\Modules\QrAccess\Listeners\EndCustomerSessionsOnTableClose;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class QrAccessServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(TableSessionClosed::class, EndCustomerSessionsOnTableClose::class);
    }
}
