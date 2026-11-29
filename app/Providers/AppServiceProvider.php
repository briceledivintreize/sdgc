<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->assertNodeRole();

        // Garde-fous Eloquent : attributs inconnus, chargements paresseux (N+1) et
        // accès à des attributs absents lèvent une exception hors production.
        Model::shouldBeStrict(! $this->app->isProduction());

        RateLimiter::for('api', function (Request $request): Limit {
            $perMinute = (int) config('platform.rate_limits.api_per_minute', 120);

            return Limit::perMinute($perMinute)->by($request->user()?->getAuthIdentifier() ?? $request->ip());
        });
    }

    private function assertNodeRole(): void
    {
        $role = config('platform.node.role');

        if (! in_array($role, ['cloud', 'edge'], true)) {
            throw new InvalidArgumentException("APP_NODE_ROLE invalide : « {$role} » (attendu : cloud ou edge).");
        }
    }
}
