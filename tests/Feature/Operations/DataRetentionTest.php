<?php

declare(strict_types=1);

use App\Modules\Operations\Models\RetentionRun;
use App\Support\Privacy\RetentionPolicy;
use App\Support\Privacy\RetentionTask;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/*
| Conservation des données personnelles — cahier §17 ; décision D7 ;
| docs/15-donnees-personnelles.md R185 à R190.
*/

it('anonymise les données des clients après 90 jours, sans toucher aux montants (R185, R186)', function (): void {
    dayWithPersonalData();
    $financial = financialFingerprint();
    expect(personalDataLeft())->toBe(['orders' => 2, 'items' => 2, 'messages' => 1, 'service_requests' => 1, 'payments' => 1]);

    // À 89 jours : rien n'est encore échu (seules les sessions client, après 30 jours, le sont).
    $this->travel(89)->days();
    $this->artisan('sgdc:data:retention')->assertSuccessful();
    expect(personalDataLeft()['orders'])->toBe(2);

    $this->travel(2)->days();
    $this->artisan('sgdc:data:retention')->assertSuccessful();

    expect(personalDataLeft())->toBe(['orders' => 0, 'items' => 0, 'messages' => 0, 'service_requests' => 0, 'payments' => 0])
        ->and(financialFingerprint())->toEqual($financial)
        ->and(DB::table('conversations')->count())->toBe(1)
        ->and(RetentionRun::query()->orderByDesc('id')->first()?->counts)
        ->toEqual(['chat_messages' => 1, 'customer_sessions' => 0, 'orders' => 4, 'payments' => 1, 'service_requests' => 1]);

    // Idempotent : une nouvelle exécution ne trouve plus rien.
    $this->artisan('sgdc:data:retention')->assertSuccessful();
    expect(array_sum(RetentionRun::query()->orderByDesc('id')->first()?->counts ?? [1]))->toBe(0);
});

it('purge les sessions client terminées depuis 30 jours, en gardant les commandes (R187)', function (): void {
    dayWithPersonalData();
    $orders = DB::table('orders')->count();

    $this->travel(29)->days();
    $this->artisan('sgdc:data:retention')->assertSuccessful();
    expect(DB::table('customer_sessions')->count())->toBe(1);

    $this->travel(2)->days();
    $this->artisan('sgdc:data:retention')->assertSuccessful();

    expect(DB::table('customer_sessions')->count())->toBe(0)
        ->and(DB::table('orders')->count())->toBe($orders)
        ->and(DB::table('orders')->whereNotNull('customer_session_id')->count())->toBe(0)
        ->and(DB::table('service_requests')->whereNotNull('customer_session_id')->count())->toBe(0);
});

it('ne modifie rien en simulation, et le dit (R190)', function (): void {
    dayWithPersonalData();
    $this->travel(91)->days();

    $this->artisan('sgdc:data:retention --dry-run')
        ->expectsOutputToContain('Simulation, rien n’a été modifié')
        ->assertSuccessful();

    expect(personalDataLeft()['orders'])->toBe(2)
        ->and(RetentionRun::query()->sole()->only(['dry_run', 'status']))->toBe(['dry_run' => true, 'status' => 'succeeded'])
        ->and(RetentionRun::query()->sole()->counts['orders'])->toBe(4)
        ->and(RetentionRun::lastSucceeded())->toBeNull();
});

it('applique un plancher de 7 jours aux durées configurées (docs/15)', function (): void {
    config(['operations.retention.customer_data_days' => 0, 'operations.retention.customer_sessions_days' => -5]);
    $policy = RetentionPolicy::fromConfig(CarbonImmutable::parse('2026-12-01 12:00', 'UTC'));

    expect($policy->customerDataBefore->toDateString())->toBe('2026-11-24')
        ->and($policy->sessionsBefore->toDateString())->toBe('2026-11-24');

    dayWithPersonalData();
    $this->artisan('sgdc:data:retention')->assertSuccessful();
    expect(personalDataLeft()['orders'])->toBe(2);
});

it('annule tout et alerte si une tâche échoue (R188, R189)', function (): void {
    dayWithPersonalData();
    $this->travel(91)->days();
    $this->app->instance('test.failing-retention', new class implements RetentionTask
    {
        public function name(): string
        {
            return 'zz_failing';
        }

        public function run(RetentionPolicy $policy, bool $dryRun): int
        {
            throw new RuntimeException('panne simulée');
        }
    });
    $this->app->tag(['test.failing-retention'], RetentionTask::TAG);
    Log::spy();

    $this->artisan('sgdc:data:retention')->assertFailed();

    expect(personalDataLeft()['orders'])->toBe(2)
        ->and(RetentionRun::query()->sole()->only(['status', 'error']))->toBe(['status' => 'failed', 'error' => 'panne simulée']);
    Log::shouldHaveReceived('critical')->withArgs(fn (string $message): bool => $message === 'data_retention.failed')->once();
});

it('est planifiée chaque jour (R188)', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e): bool => str_contains((string) $e->command, 'sgdc:data:retention'));

    expect($event?->expression)->toBe('30 3 * * *');
});
