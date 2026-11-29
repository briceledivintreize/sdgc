<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Providers;

use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\FloorManagement\Services\EloquentTableDirectory;
use Illuminate\Support\ServiceProvider;

final class FloorManagementServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TableDirectory::class, EloquentTableDirectory::class);
        $this->app->bind(TableSessions::class, EloquentTableDirectory::class);
    }
}
