<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Providers;

use App\Modules\CashRegister\Contracts\CashDrawer;
use App\Modules\CashRegister\Contracts\CashReports;
use App\Modules\CashRegister\Services\EloquentCashDrawer;
use Illuminate\Support\ServiceProvider;

final class CashRegisterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CashDrawer::class, EloquentCashDrawer::class);
        $this->app->bind(CashReports::class, EloquentCashDrawer::class);
    }
}
