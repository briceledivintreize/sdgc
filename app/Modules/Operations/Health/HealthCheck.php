<?php

declare(strict_types=1);

namespace App\Modules\Operations\Health;

use App\Modules\Operations\Models\BackupRun;
use App\Modules\Operations\Models\RetentionRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * État détaillé des composants (docs/14 R178). Chaque contrôle renvoie un statut et un
 * court constat lisible, sans secret ni donnée métier.
 */
final readonly class HealthCheck
{
    /** Battement de l'ordonnanceur, écrit chaque minute (routes/console.php). */
    public const HEARTBEAT_KEY = 'operations:scheduler:heartbeat';

    /** @return array{status: 'ok'|'degraded', checked_at: string, checks: array<string, array{status: 'ok'|'failed'|'skipped', detail: string}>} */
    public function run(): array
    {
        $checks = [
            'database' => $this->guard(fn (): array => $this->database()),
            'cache' => $this->guard(fn (): array => $this->cache()),
            'queue' => $this->guard(fn (): array => $this->queue()),
            'realtime' => $this->guard(fn (): array => $this->realtime()),
            'disk' => $this->guard(fn (): array => $this->disk()),
            'scheduler' => $this->guard(fn (): array => $this->scheduler()),
            'backup' => $this->guard(fn (): array => $this->backup()),
            'backup_verification' => $this->guard(fn (): array => $this->verification()),
            'data_retention' => $this->guard(fn (): array => $this->retention()),
        ];

        $failed = array_filter($checks, fn (array $c): bool => $c['status'] === 'failed');

        return [
            'status' => $failed === [] ? 'ok' : 'degraded',
            'checked_at' => now('UTC')->toIso8601ZuluString(),
            'checks' => $checks,
        ];
    }

    /** @return array{status: 'ok'|'failed', detail: string} */
    private function database(): array
    {
        $start = hrtime(true);
        DB::select('select 1');
        $ms = intdiv(hrtime(true) - $start, 1_000_000);

        return self::ok("répond en {$ms} ms");
    }

    /** @return array{status: 'ok'|'failed', detail: string} */
    private function cache(): array
    {
        $key = 'operations:health:'.Str::random(8);
        Cache::put($key, 'ok', 30);
        $read = Cache::get($key);
        Cache::forget($key);

        return $read === 'ok' ? self::ok('lecture et écriture') : self::failed('relecture impossible');
    }

    /** @return array{status: 'ok'|'failed'|'skipped', detail: string} */
    private function queue(): array
    {
        $t = self::thresholds();
        $failed = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subHours($t['failed_jobs_hours']))->count();

        if ($failed > 0) {
            return self::failed("{$failed} tâche(s) en échec sur {$t['failed_jobs_hours']} h");
        }

        if (config('queue.default') !== 'database') {
            return config('queue.default') === 'sync'
                ? self::skipped('exécution immédiate (sync)')
                : self::ok('aucune tâche en échec');
        }

        $oldest = DB::table('jobs')->whereNull('reserved_at')->min('available_at');

        if ($oldest !== null && (int) $oldest < now()->subMinutes($t['queue_wait_minutes'])->getTimestamp()) {
            return self::failed("tâche en attente depuis plus de {$t['queue_wait_minutes']} min : le worker ne tourne pas ?");
        }

        return self::ok(DB::table('jobs')->count().' tâche(s) en attente');
    }

    /** @return array{status: 'ok'|'failed'|'skipped', detail: string} */
    private function realtime(): array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return self::skipped('temps réel non configuré');
        }

        $host = (string) config('broadcasting.connections.reverb.options.host');
        $port = (int) config('broadcasting.connections.reverb.options.port');
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $code, $message, 2.0);

        if ($socket === false) {
            return self::failed('serveur temps réel injoignable');
        }

        fclose($socket);

        return self::ok('serveur temps réel joignable');
    }

    /** @return array{status: 'ok'|'failed', detail: string} */
    private function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        if ($free === false || $total === false || $total <= 0) {
            return self::failed('espace disque illisible');
        }

        $percent = (int) floor($free * 100 / $total);

        return $percent < self::thresholds()['disk_free_percent']
            ? self::failed("{$percent} % d’espace libre")
            : self::ok("{$percent} % d’espace libre");
    }

    /** @return array{status: 'ok'|'failed', detail: string} */
    private function scheduler(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);
        $limit = self::thresholds()['scheduler_minutes'];

        if (! is_string($beat) || CarbonImmutable::parse($beat)->lt(now()->subMinutes($limit))) {
            return self::failed("aucun battement depuis {$limit} min : l’ordonnanceur ne tourne pas ?");
        }

        return self::ok('battement à '.CarbonImmutable::parse($beat)->utc()->format('H:i').' UTC');
    }

    /** @return array{status: 'ok'|'failed', detail: string} */
    private function backup(): array
    {
        $hours = self::thresholds()['backup_hours'];
        $last = BackupRun::lastSucceeded('backup');

        if ($last === null) {
            return self::failed('aucune sauvegarde réussie');
        }

        return $last->started_at->lt(now()->subHours($hours))
            ? self::failed("dernière sauvegarde réussie il y a plus de {$hours} h")
            : self::ok("{$last->backup_id}");
    }

    /** @return array{status: 'ok'|'failed', detail: string} */
    private function verification(): array
    {
        $days = self::thresholds()['verify_days'];
        $last = BackupRun::lastSucceeded('verify');

        if ($last === null) {
            return self::failed('aucune restauration de contrôle réussie');
        }

        return $last->started_at->lt(now()->subDays($days))
            ? self::failed("dernière restauration de contrôle il y a plus de {$days} jours")
            : self::ok("{$last->backup_id} restaurée avec succès");
    }

    /** @return array{status: 'ok'|'failed', detail: string} docs/15 R189 */
    private function retention(): array
    {
        $hours = self::thresholds()['retention_hours'];
        $last = RetentionRun::lastSucceeded();

        if ($last === null) {
            return self::failed('conservation des données jamais exécutée');
        }

        return $last->started_at->lt(now()->subHours($hours))
            ? self::failed("conservation des données non exécutée depuis plus de {$hours} h")
            : self::ok('exécutée le '.$last->started_at->utc()->format('Y-m-d H:i').' UTC');
    }

    /**
     * @param  callable(): array{status: 'ok'|'failed'|'skipped', detail: string}  $check
     * @return array{status: 'ok'|'failed'|'skipped', detail: string}
     */
    private function guard(callable $check): array
    {
        try {
            return $check();
        } catch (Throwable $e) {
            report($e);

            // Le message d'exception n'est pas renvoyé : il peut contenir des détails de connexion.
            return self::failed('contrôle impossible : '.class_basename($e));
        }
    }

    /** @return array{queue_wait_minutes: int, failed_jobs_hours: int, disk_free_percent: int, scheduler_minutes: int, backup_hours: int, verify_days: int, retention_hours: int} */
    private static function thresholds(): array
    {
        /** @var array{queue_wait_minutes: int, failed_jobs_hours: int, disk_free_percent: int, scheduler_minutes: int, backup_hours: int, verify_days: int, retention_hours: int} */
        return config('operations.health.thresholds');
    }

    /** @return array{status: 'ok', detail: string} */
    private static function ok(string $detail): array
    {
        return ['status' => 'ok', 'detail' => $detail];
    }

    /** @return array{status: 'failed', detail: string} */
    private static function failed(string $detail): array
    {
        return ['status' => 'failed', 'detail' => $detail];
    }

    /** @return array{status: 'skipped', detail: string} */
    private static function skipped(string $detail): array
    {
        return ['status' => 'skipped', 'detail' => $detail];
    }
}
