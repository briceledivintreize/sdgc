<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\QrAccess\Contracts\CustomerSessions;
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

        RateLimiter::for('api', function (Request $request): Limit|array {
            $perMinute = (int) config('platform.rate_limits.api_per_minute', 120);
            $userId = $request->user()?->getAuthIdentifier();

            if ($userId !== null) {
                return Limit::perMinute($perMinute)->by('user:'.$userId);
            }

            // docs/18 : un client est compté par téléphone (cookie de session client), pas par
            // adresse IP, partagée par tout le Wi-Fi du lieu. Le plafond par adresse demeure.
            $customer = $request->cookie(CustomerSessions::COOKIE);

            if (is_string($customer) && $customer !== '') {
                return [
                    Limit::perMinute($perMinute)->by('customer:'.hash('sha256', $customer)),
                    Limit::perMinute($perMinute * (int) config('platform.rate_limits.shared_ip_factor', 10))->by('shared-ip:'.$request->ip()),
                ];
            }

            return Limit::perMinute($perMinute)->by('anonymous-ip:'.$request->ip());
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
