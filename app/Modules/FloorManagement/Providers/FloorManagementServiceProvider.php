<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Providers;

use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\FloorManagement\Events\TableSessionClosed;
use App\Modules\FloorManagement\Events\TableSessionOpened;
use App\Modules\FloorManagement\Privacy\AnonymizeServiceRequestNotes;
use App\Modules\FloorManagement\Privacy\EraseServiceRequestNotes;
use App\Modules\FloorManagement\Services\EloquentTableDirectory;
use App\Support\Privacy\ErasureTask;
use App\Support\Privacy\RetentionTask;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use App\Support\Realtime\RealtimeEvent;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class FloorManagementServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // docs/15 R188 : ce module efface lui-même ses données personnelles échues.
        $this->app->tag([AnonymizeServiceRequestNotes::class], RetentionTask::TAG);
        $this->app->tag([EraseServiceRequestNotes::class], ErasureTask::TAG);

        $this->app->bind(TableDirectory::class, EloquentTableDirectory::class);
        $this->app->bind(TableSessions::class, EloquentTableDirectory::class);
    }

    public function boot(): void
    {
        // §15.3 : ouverture et clôture de table, diffusées au plan de salle après validation (R126).
        Event::listen(TableSessionOpened::class, fn (TableSessionOpened $e) => Realtime::afterCommit(
            new RealtimeEvent('TableSessionOpened', [Channels::floor($e->establishmentId)], ['table_id' => $e->tableId]),
        ));
        Event::listen(TableSessionClosed::class, fn (TableSessionClosed $e) => Realtime::afterCommit(
            new RealtimeEvent('TableSessionClosed', [Channels::floor($e->establishmentId)], ['table_id' => $e->tableId]),
        ));

        // R120 : demandes des clients limitées par session client et par IP.
        RateLimiter::for('service-requests', function (Request $request): array {
            $perMinute = (int) config('platform.rate_limits.service_requests_per_minute', 6);

            return [
                // Clé dérivée du cookie (jamais le secret lui-même dans le cache).
                Limit::perMinute($perMinute)->by('service-session:'.hash('sha256', is_string($cookie = $request->cookie('sgdc_customer_session')) ? $cookie : 'none')),
                Limit::perMinute($perMinute * (int) config('platform.rate_limits.shared_ip_factor', 10))->by('service-ip:'.$request->ip()),
            ];
        });
    }
}
