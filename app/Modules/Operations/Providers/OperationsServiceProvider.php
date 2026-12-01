<?php

declare(strict_types=1);

namespace App\Modules\Operations\Providers;

use App\Modules\Operations\Backup\BackupManager;
use App\Modules\Operations\Backup\PostgresTools;
use App\Modules\Operations\Console\BackupFetchCommand;
use App\Modules\Operations\Console\BackupKeyCommand;
use App\Modules\Operations\Console\BackupListCommand;
use App\Modules\Operations\Console\BackupRunCommand;
use App\Modules\Operations\Console\BackupVerifyCommand;
use App\Modules\Operations\Console\HealthCommand;
use App\Modules\Operations\Console\PreflightCommand;
use App\Modules\Operations\Console\RetentionCommand;
use Illuminate\Support\ServiceProvider;

/** Exploitation : sauvegardes, supervision, contrôle de configuration (docs/14). */
final class OperationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BackupManager::class, fn (): BackupManager => new BackupManager(PostgresTools::fromConfig()));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                BackupKeyCommand::class,
                BackupRunCommand::class,
                BackupVerifyCommand::class,
                BackupFetchCommand::class,
                BackupListCommand::class,
                HealthCommand::class,
                PreflightCommand::class,
                RetentionCommand::class,
            ]);
        }
    }
}
