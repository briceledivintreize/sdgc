<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Providers;

use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\Organizations;
use App\Modules\Tenancy\Http\Middleware\ResolveEstablishmentContext;
use App\Modules\Tenancy\Services\EloquentMemberships;
use App\Modules\Tenancy\Services\EloquentOrganizations;
use App\Support\Tenancy\TenantContext;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // « scoped » : un contexte neuf par requête et par tâche de file.
        $this->app->scoped(TenantContext::class);
        $this->app->bind(Memberships::class, EloquentMemberships::class);
        $this->app->bind(Organizations::class, EloquentOrganizations::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('establishment.context', ResolveEstablishmentContext::class);
    }
}
