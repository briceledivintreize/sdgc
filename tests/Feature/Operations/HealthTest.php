<?php

declare(strict_types=1);

use App\Modules\Operations\Health\HealthCheck;
use App\Modules\Operations\Models\BackupRun;
use App\Modules\Operations\Models\RetentionRun;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/*
| Supervision — cahier §18, §23.1 ; docs/14-preproduction.md R178, R179.
*/

const HEALTH_TOKEN = 'jeton-de-supervision-de-test-0123456789';

beforeEach(function (): void {
    config([
        'operations.health.token' => HEALTH_TOKEN,
        // Le disque de la machine de test ne doit pas décider du résultat.
        'operations.health.thresholds.disk_free_percent' => 0,
    ]);
});

function healthy(): void
{
    Cache::put(HealthCheck::HEARTBEAT_KEY, now('UTC')->toIso8601String(), 3600);
    foreach (['backup', 'verify'] as $kind) {
        BackupRun::query()->create(['kind' => $kind, 'status' => 'succeeded', 'backup_id' => 'sgdc-20261130-023000', 'started_at' => now()->subHours(2)]);
    }
    RetentionRun::query()->create(['status' => 'succeeded', 'dry_run' => false, 'started_at' => now()->subHours(3), 'counts' => []]);
}

it('est invisible sans le bon jeton (R178)', function (?string $configured, ?string $sent): void {
    config(['operations.health.token' => $configured]);

    $this->getJson(api('/system/health'), $sent === null ? [] : ['Authorization' => "Bearer {$sent}"])->assertNotFound();
})->with([
    'non configuré' => [null, null],
    'configuré vide, jeton vide' => ['', ''],
    'sans jeton' => [HEALTH_TOKEN, null],
    'mauvais jeton' => [HEALTH_TOKEN, 'jeton-de-supervision-de-test-0123456788'],
]);

it('signale chaque composant en défaut, sans secret ni donnée métier (R178)', function (): void {
    $response = $this->getJson(api('/system/health'), ['Authorization' => 'Bearer '.HEALTH_TOKEN])
        ->assertStatus(503)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('status', 'degraded')
        ->assertJsonPath('checks.database.status', 'ok')
        ->assertJsonPath('checks.cache.status', 'ok')
        ->assertJsonPath('checks.realtime.status', 'skipped')
        ->assertJsonPath('checks.scheduler.status', 'failed')
        ->assertJsonPath('checks.backup.status', 'failed')
        ->assertJsonPath('checks.backup_verification.status', 'failed')
        ->assertJsonPath('checks.data_retention.status', 'failed');

    $body = (string) $response->getContent();
    foreach (array_filter([config('database.connections.pgsql.password'), config('database.connections.pgsql.username'), config('app.key')]) as $secret) {
        expect($body)->not->toContain((string) $secret);
    }
});

it('répond 200 quand tout va bien, et repère une sauvegarde trop ancienne (R178)', function (): void {
    healthy();

    $this->getJson(api('/system/health'), ['Authorization' => 'Bearer '.HEALTH_TOKEN])
        ->assertOk()->assertJsonPath('status', 'ok');

    BackupRun::query()->where('kind', 'backup')->update(['started_at' => now()->subHours(27)]);
    $this->getJson(api('/system/health'), ['Authorization' => 'Bearer '.HEALTH_TOKEN])
        ->assertStatus(503)->assertJsonPath('checks.backup.status', 'failed');
});

it('repère les tâches en échec et le worker arrêté (R178)', function (): void {
    healthy();
    config(['queue.default' => 'database']);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(10)->getTimestamp(), 'created_at' => now()->subMinutes(10)->getTimestamp()]);

    $this->getJson(api('/system/health'), ['Authorization' => 'Bearer '.HEALTH_TOKEN])
        ->assertStatus(503)->assertJsonPath('checks.queue.status', 'failed');

    DB::table('jobs')->delete();
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->subHour()]);
    $this->getJson(api('/system/health'), ['Authorization' => 'Bearer '.HEALTH_TOKEN])
        ->assertJsonPath('checks.queue.detail', '1 tâche(s) en échec sur 24 h');
});

it('alerte au niveau critique quand le contrôle planifié échoue (R179)', function (): void {
    Log::spy();

    $this->artisan('sgdc:health --alert')->assertFailed();
    Log::shouldHaveReceived('critical')->withArgs(fn (string $message, array $context): bool => $message === 'health.degraded'
        && isset($context['failed']['scheduler'], $context['failed']['backup']))->once();

    healthy();
    $this->artisan('sgdc:health --alert')->assertSuccessful();
});

it('bat chaque minute dans l’ordonnanceur (R178)', function (): void {
    // Seule la tâche du battement est exécutée : les autres tâches planifiées n'ont rien à faire ici.
    $event = collect(app(Schedule::class)->events())->first(fn ($e): bool => $e->description === 'operations:heartbeat');
    expect($event?->expression)->toBe('* * * * *');
    $event->run(app());

    expect(Cache::get(HealthCheck::HEARTBEAT_KEY))->toBeString();
});
