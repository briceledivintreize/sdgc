<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Providers;

use App\Modules\IdentityAccess\Console\SyncPermissionsCommand;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\RoleAssignments;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\IdentityAccess\Services\DatabaseAuthorizer;
use App\Modules\IdentityAccess\Services\DatabaseRoleAssignments;
use App\Modules\IdentityAccess\Services\EloquentUserDirectory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class IdentityAccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // « scoped » : les permissions mémorisées ne survivent pas à la requête.
        $this->app->scoped(Authorizer::class, DatabaseAuthorizer::class);
        $this->app->bind(RoleAssignments::class, DatabaseRoleAssignments::class);
        $this->app->bind(UserDirectory::class, EloquentUserDirectory::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncPermissionsCommand::class]);
        }

        // Création de comptes et parcours publics d'invitation : anti-abus (§17).
        RateLimiter::for('auth', fn (Request $request): Limit => Limit::perMinute(
            (int) config('platform.rate_limits.auth_per_minute', 10),
        )->by($request->ip()));
    }
}
