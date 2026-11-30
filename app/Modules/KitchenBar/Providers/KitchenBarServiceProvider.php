<?php

declare(strict_types=1);

namespace App\Modules\KitchenBar\Providers;

use App\Modules\KitchenBar\Contracts\StationAccess;
use App\Modules\KitchenBar\Services\EloquentStationAccess;
use Illuminate\Support\ServiceProvider;

final class KitchenBarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StationAccess::class, EloquentStationAccess::class);
    }
}
