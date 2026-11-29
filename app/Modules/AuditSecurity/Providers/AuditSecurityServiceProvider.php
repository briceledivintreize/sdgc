<?php

declare(strict_types=1);

namespace App\Modules\AuditSecurity\Providers;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\AuditSecurity\Services\DatabaseAuditLogger;
use Illuminate\Support\ServiceProvider;

final class AuditSecurityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AuditLogger::class, DatabaseAuditLogger::class);
    }
}
