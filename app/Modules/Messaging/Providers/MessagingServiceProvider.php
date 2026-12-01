<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Providers;

use App\Modules\Messaging\Contracts\Notifier;
use App\Modules\Messaging\Privacy\EraseChatMessages;
use App\Modules\Messaging\Privacy\PurgeChatMessages;
use App\Modules\Messaging\Services\DatabaseNotifier;
use App\Support\Privacy\ErasureTask;
use App\Support\Privacy\RetentionTask;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class MessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // docs/15 R188 : ce module efface lui-même ses données personnelles échues.
        $this->app->tag([PurgeChatMessages::class], RetentionTask::TAG);
        $this->app->tag([EraseChatMessages::class], ErasureTask::TAG);

        $this->app->bind(Notifier::class, DatabaseNotifier::class);
    }

    public function boot(): void
    {
        // R160 : anti-spam du chat client, par commande (jeton haché) et par adresse IP.
        RateLimiter::for('chat', function (Request $request): array {
            $token = $request->route('trackingToken');

            return [
                Limit::perMinute(5)->by('chat-order:'.hash('sha256', is_string($token) ? $token : 'none')),
                // docs/18 : plafond pour tout le Wi-Fi du lieu (adresse IP partagée).
                Limit::perMinute(5 * (int) config('platform.rate_limits.shared_ip_factor', 10))->by('chat-ip:'.$request->ip()),
            ];
        });
    }
}
