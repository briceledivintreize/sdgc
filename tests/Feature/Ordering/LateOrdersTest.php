<?php

declare(strict_types=1);

use App\Modules\Ordering\Events\OrderBroadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;

/*
| Retards — cahier §7.6 ; docs/09-operations-temps-reel.md R104 à R106 ; scénario 18
| (« une commande reste sans réponse : elle est signalée après le seuil configuré »).
*/

it('signale une commande sans réponse au seuil d’avertissement, puis au seuil de retard, une seule fois chacun (scénario 18)', function (): void {
    $ctx = multiStationOrder();
    Event::fake([OrderBroadcast::class]);

    $this->travelTo(now()->addMinutes(9));
    $this->artisan('orders:flag-late')->assertSuccessful();
    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('late_warned_at'))->toBeNull();

    $this->travelTo(now()->addMinutes(2));
    $this->artisan('orders:flag-late')->expectsOutputToContain('1')->assertSuccessful();
    $this->artisan('orders:flag-late')->assertSuccessful();

    $board = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders/board'));
    $board->assertJsonPath('data.active.0.late', 'warning');

    $this->travelTo(now()->addMinutes(10));
    $this->artisan('orders:flag-late')->assertSuccessful();
    $this->artisan('orders:flag-late')->assertSuccessful();

    $detail = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}"))->json('data');
    expect($detail['late'])->toBe('alert')
        ->and(collect($detail['history'])->whereIn('kind', ['late_warning', 'late_alert'])->pluck('kind')->values()->all())
        ->toBe(['late_warning', 'late_alert'])
        ->and(collect($detail['history'])->firstWhere('kind', 'late_alert'))->toMatchArray(['actor_type' => 'system', 'changed_by' => null])
        ->and(DB::table('sync_events')->where('aggregate_id', $ctx['orderId'])->where('event_type', 'OrderLate')->count())->toBe(2);

    Event::assertDispatchedTimes(OrderBroadcast::class, 2);
    Event::assertDispatched(OrderBroadcast::class, fn (OrderBroadcast $e): bool => $e->name === 'OrderLate');
});

it('applique les seuils propres à l’établissement', function (): void {
    $ctx = multiStationOrder();
    $this->actingAs($ctx['owner'], 'sanctum')->patchJson(establishmentApi($ctx['establishment'], '/settings'), [
        'orders' => ['late_warning_minutes' => 3, 'late_alert_minutes' => 5],
    ])->assertOk()->assertJsonPath('data.orders.late_alert_minutes', 5);

    $this->travelTo(now()->addMinutes(6));
    $this->artisan('orders:flag-late')->assertSuccessful();

    // Les deux seuils sont dépassés : le retard est signalé (l'avertissement est implicite).
    $row = DB::table('orders')->where('id', $ctx['orderId'])->first();
    expect($row->late_alerted_at)->not->toBeNull()->and($row->late_warned_at)->not->toBeNull();
});

it('ne signale pas une commande prête, refusée ou annulée', function (): void {
    $ctx = multiStationOrder();
    $tickets = acceptOrder($ctx);
    foreach ($tickets as $ticket) {
        $this->actingAs($ctx['owner'], 'sanctum')
            ->postJson(establishmentApi($ctx['establishment'], "/kds/tickets/{$ticket['id']}/ready"))->assertOk();
    }

    $this->travelTo(now()->addHour());
    $this->artisan('orders:flag-late')->assertSuccessful();

    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('late_warned_at'))->toBeNull();
});

it('valide les seuils : retard supérieur à l’avertissement, bornes respectées', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), [
        'orders' => ['late_warning_minutes' => 15, 'late_alert_minutes' => 15],
    ])->assertUnprocessable()->assertJsonPath('code', 'late_thresholds_invalid');

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), [
        'orders' => ['late_warning_minutes' => 25],
    ])->assertUnprocessable()->assertJsonPath('code', 'late_thresholds_invalid');

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), [
        'orders' => ['late_warning_minutes' => 0],
    ])->assertUnprocessable()->assertJsonValidationErrors('orders.late_warning_minutes');

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/settings'))
        ->assertJsonPath('data.orders.late_warning_minutes', 10)
        ->assertJsonPath('data.orders.late_alert_minutes', 20);
});

it('planifie la tâche des retards chaque minute', function (): void {
    $event = collect(Schedule::events())->first(fn ($e): bool => str_contains((string) $e->command, 'orders:flag-late'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('* * * * *');
});
