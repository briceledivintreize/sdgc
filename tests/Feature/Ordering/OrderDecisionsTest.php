<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Ordering\Events\OrderBroadcast;
use App\Modules\Ordering\Models\Order;
use App\Support\Realtime\Channels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/*
| Décisions du personnel sur une commande — cahier §7.2, §7.3, §15.2 ;
| docs/09-operations-temps-reel.md R86 à R92, R100 à R102 ; scénarios 3 et 13.
*/

it('accepte une commande et crée un ticket par poste (scénario 3)', function (): void {
    $ctx = multiStationOrder();

    $response = $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/accept"))
        ->assertOk()
        ->assertJsonPath('data.status', 'accepted')
        ->assertJsonPath('data.version', 2)
        ->assertJsonCount(2, 'data.tickets');

    $tickets = collect($response->json('data.tickets'))->keyBy('station_name');
    $items = collect($response->json('data.items'));

    // Chaque ligne va au bon poste ; la commande reste une seule commande.
    expect($tickets->keys()->sort()->values()->all())->toBe(['Bar', 'Cuisine'])
        ->and($tickets['Bar']['station_id'])->toBe($ctx['barId'])
        ->and($tickets['Cuisine']['station_id'])->toBe($ctx['kitchenId'])
        ->and($items->firstWhere('name.fr', 'Mojito')['preparation_ticket_id'])->toBe($tickets['Bar']['id'])
        ->and($items->firstWhere('name.fr', 'Poulet DG')['preparation_ticket_id'])->toBe($tickets['Cuisine']['id'])
        ->and(Order::query()->withoutGlobalScopes()->count())->toBe(1);

    $history = collect($response->json('data.history'));
    expect($history->last())->toMatchArray([
        'kind' => 'status_changed', 'from_status' => 'submitted', 'to_status' => 'accepted',
        'actor_type' => 'staff', 'changed_by' => $ctx['owner']->id,
    ])->and($history->last()['actor_name'])->toBe($ctx['owner']->name);

    expect(DB::table('sync_events')->where('aggregate_id', $ctx['orderId'])->where('event_type', 'OrderAccepted')->count())->toBe(1);
});

it('route vers le poste par défaut une ligne dont le poste a été désactivé', function (): void {
    $ctx = multiStationOrder();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->patchJson(establishmentApi($ctx['establishment'], "/preparation-stations/{$ctx['barId']}"), ['status' => 'inactive'])
        ->assertOk();

    $tickets = acceptOrder($ctx);

    expect(array_keys($tickets))->toBe(['Cuisine']);
});

it('refuse d’accepter deux fois : le second reçoit 409 et aucun ticket n’est dupliqué (R92)', function (): void {
    $ctx = multiStationOrder();
    acceptOrder($ctx);

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/accept"))
        ->assertStatus(409)
        ->assertJsonPath('code', 'order_transition_invalid')
        ->assertJsonPath('context.status', 'accepted');

    expect(DB::table('preparation_tickets')->where('order_id', $ctx['orderId'])->count())->toBe(2);
});

it('réserve les décisions aux permissions dédiées', function (string $path, string $method, array $body): void {
    $ctx = multiStationOrder();
    $waiter = memberOf($ctx['establishment'], SystemRole::Waiter);
    $kitchen = memberOf($ctx['establishment'], SystemRole::Kitchen);

    foreach ([$waiter, $kitchen] as $user) {
        $this->actingAs($user, 'sanctum')
            ->json($method, establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}{$path}"), $body)
            ->assertForbidden();
    }
})->with([
    'accepter' => ['/accept', 'POST', []],
    'refuser' => ['/reject', 'POST', ['reason' => 'Cuisine fermée']],
    'mettre en attente' => ['/hold', 'POST', ['reason' => 'Attente client']],
    'reprendre' => ['/resume', 'POST', []],
    'annuler' => ['/cancel', 'POST', ['reason' => 'Client parti']],
    'priorité' => ['/priority', 'PUT', ['priority' => 'urgent', 'reason' => 'Client pressé']],
]);

it('autorise le responsable de salle à accepter une commande', function (): void {
    $ctx = multiStationOrder();
    $floor = memberOf($ctx['establishment'], SystemRole::FloorManager);

    $this->actingAs($floor, 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/accept"))
        ->assertOk()->assertJsonPath('data.status', 'accepted');
});

it('refuse une commande avec un motif obligatoire, visible par le client (R87)', function (): void {
    $ctx = multiStationOrder();

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/reject"), ['reason' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/reject"), ['reason' => 'Cuisine fermée ce soir'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.items.0.status', 'cancelled')
        ->assertJsonPath('data.items.0.cancelled_reason', 'Cuisine fermée ce soir');

    $this->getJson(api("/public/orders/{$ctx['trackingToken']}"))
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.status_reason', 'Cuisine fermée ce soir');
});

it('annule après acceptation avec motif, auteur et heure (scénario 13)', function (): void {
    $ctx = multiStationOrder();
    acceptOrder($ctx);
    $floor = memberOf($ctx['establishment'], SystemRole::FloorManager);

    $this->actingAs($floor, 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/cancel"), [])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');

    $this->travelTo(now()->addMinutes(3));
    $response = $this->actingAs($floor, 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/cancel"), ['reason' => 'Le client est parti'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $last = collect($response->json('data.history'))->last();
    expect($last)->toMatchArray([
        'from_status' => 'accepted', 'to_status' => 'cancelled', 'reason' => 'Le client est parti',
        'actor_type' => 'staff', 'changed_by' => $floor->id,
    ])->and($last['created_at'])->toBe(now()->toIso8601String());

    // Lignes et tickets annulés : les postes arrêtent la préparation.
    expect(collect($response->json('data.items'))->pluck('status')->unique()->all())->toBe(['cancelled'])
        ->and(collect($response->json('data.tickets'))->pluck('status')->unique()->all())->toBe(['cancelled'])
        ->and(Order::query()->withoutGlobalScopes()->find($ctx['orderId'])?->cancelled_at?->toIso8601String())->toBe(now()->toIso8601String());
});

it('n’annule pas une commande non acceptée : on la refuse (R89)', function (): void {
    $ctx = multiStationOrder();

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/cancel"), ['reason' => 'Erreur'])
        ->assertStatus(409)->assertJsonPath('code', 'order_transition_invalid');
});

it('met en attente puis reprend une commande (R88)', function (): void {
    $ctx = multiStationOrder();
    $tickets = acceptOrder($ctx);

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/hold"), ['reason' => 'La table change de place'])
        ->assertOk()->assertJsonPath('data.status', 'on_hold');

    // Les postes ne peuvent plus avancer tant que la commande est en attente.
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/kds/tickets/{$tickets['Bar']['id']}/start"))
        ->assertStatus(409)->assertJsonPath('code', 'order_on_hold');

    // Rien n'a commencé : la reprise rend « acceptée ».
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/resume"))
        ->assertOk()->assertJsonPath('data.status', 'accepted');

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/kds/tickets/{$tickets['Bar']['id']}/start"))->assertOk();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/hold"), ['reason' => 'Rupture de menthe'])
        ->assertOk();

    // Une préparation avait commencé : la reprise rend « en préparation ».
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/resume"))
        ->assertOk()->assertJsonPath('data.status', 'in_preparation');
});

it('trace une priorité manuelle avec auteur, heure et motif (R90)', function (): void {
    $ctx = multiStationOrder();

    $response = $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/priority"), ['priority' => 'urgent', 'reason' => 'Client pressé, train à 20 h'])
        ->assertOk()
        ->assertJsonPath('data.priority', 'urgent');

    expect(collect($response->json('data.history'))->last())->toMatchArray([
        'kind' => 'priority_changed', 'reason' => 'Client pressé, train à 20 h',
        'changed_by' => $ctx['owner']->id, 'details' => ['from' => 0, 'to' => 1],
    ]);

    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/priority"), ['priority' => 'urgent'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/priority"), ['priority' => 'immédiate', 'reason' => 'xxx'])
        ->assertUnprocessable()->assertJsonValidationErrors('priority');

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/reject"), ['reason' => 'Fermeture'])->assertOk();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/priority"), ['priority' => 'normal', 'reason' => 'Fin'])
        ->assertStatus(409)->assertJsonPath('code', 'order_finished');
});

it('présente le tableau : en cours (urgentes puis plus anciennes) et terminées récentes (R91)', function (): void {
    $ctx = readyToOrder();
    $place = function () use ($ctx): string {
        asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

        return (string) $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders'))->json('data.0.id');
    };

    $first = $place();
    $this->travelTo(now()->addMinute());
    $second = $place();
    $this->travelTo(now()->addMinute());
    $third = $place();

    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/orders/{$third}/priority"), ['priority' => 'urgent', 'reason' => 'Habitué pressé'])->assertOk();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$second}/reject"), ['reason' => 'Doublon'])->assertOk();

    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders/board'))
        ->assertOk()
        ->assertJsonPath('data.active.0.id', $third)
        ->assertJsonPath('data.active.0.priority', 'urgent')
        ->assertJsonPath('data.active.1.id', $first)
        ->assertJsonCount(2, 'data.active')
        ->assertJsonPath('data.recent.0.id', $second)
        ->assertJsonPath('meta.late_warning_minutes', 10)
        ->assertJsonPath('meta.late_alert_minutes', 20);

    // Lecture seule pour le serveur (orders.view), refus pour qui n'a pas orders.view.
    $this->actingAs(memberOf($ctx['establishment'], SystemRole::Waiter), 'sanctum')
        ->getJson(establishmentApi($ctx['establishment'], '/orders/board'))->assertOk();
    $this->actingAs(memberOf($ctx['establishment'], SystemRole::StockManager), 'sanctum')
        ->getJson(establishmentApi($ctx['establishment'], '/orders/board'))->assertForbidden();
});

it('garde au tableau une commande en cours de la veille, après la bascule de journée', function (): void {
    $this->travelTo(now('Africa/Douala')->setTime(4, 50));
    $ctx = readyToOrder();
    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    $this->travelTo(now('Africa/Douala')->setTime(5, 30));

    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders/board'))
        ->assertOk()->assertJsonCount(1, 'data.active');
});

it('diffuse après validation, avec un contenu minimal, vers le tableau, les postes et le suivi (R100, R101)', function (): void {
    $ctx = multiStationOrder();
    Event::fake([OrderBroadcast::class]);

    acceptOrder($ctx);

    Event::assertDispatched(OrderBroadcast::class, function (OrderBroadcast $e) use ($ctx): bool {
        return $e->name === 'OrderAccepted'
            && $e->channels === [
                Channels::orders($ctx['establishment']->id),
                Channels::station($ctx['establishment']->id, $ctx['barId']),
                Channels::station($ctx['establishment']->id, $ctx['kitchenId']),
            ] || $e->channels === [
                Channels::orders($ctx['establishment']->id),
                Channels::station($ctx['establishment']->id, $ctx['kitchenId']),
                Channels::station($ctx['establishment']->id, $ctx['barId']),
            ];
    });
    Event::assertDispatched(OrderBroadcast::class, fn (OrderBroadcast $e): bool => $e->channels === [Channels::tracking($ctx['orderId'])]
        && $e->name === 'OrderStatusChanged'
        && $e->payload === ['status' => 'accepted', 'version' => 2]);

    // Aucune donnée personnelle ni motif dans les événements diffusés.
    Event::assertNotDispatched(OrderBroadcast::class, fn (OrderBroadcast $e): bool => array_diff(array_keys($e->payload), ['order_id', 'status', 'version']) !== []);
});

it('n’annonce rien quand la transaction échoue', function (): void {
    $ctx = multiStationOrder();
    // Aucun poste actif : l'acceptation est refusée et annulée.
    $this->actingAs($ctx['owner'], 'sanctum')->patchJson(establishmentApi($ctx['establishment'], "/preparation-stations/{$ctx['barId']}"), ['status' => 'inactive'])->assertOk();
    DB::table('preparation_stations')->where('id', $ctx['kitchenId'])->update(['is_default' => false, 'status' => 'inactive']);
    Event::fake([OrderBroadcast::class]);

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/accept"))
        ->assertStatus(409)->assertJsonPath('code', 'no_preparation_station');

    Event::assertNotDispatched(OrderBroadcast::class);
    expect(Order::query()->withoutGlobalScopes()->find($ctx['orderId'])?->status->value)->toBe('submitted');
});

it('annonce une nouvelle commande au tableau (OrderSubmitted)', function (): void {
    $ctx = readyToOrder();
    Event::fake([OrderBroadcast::class]);

    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    Event::assertDispatched(OrderBroadcast::class, fn (OrderBroadcast $e): bool => $e->name === 'OrderSubmitted'
        && $e->channels === [Channels::orders($ctx['establishment']->id)]);
});

it('répond 404 pour une commande inconnue ou d’un autre établissement', function (): void {
    $ctx = multiStationOrder();
    [$ownerB, $b] = ownerWithEstablishment('B');

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($ctx['establishment'], '/orders/'.Str::uuid().'/accept'))->assertNotFound();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($ctx['establishment'], '/orders/pas-un-uuid/accept'))->assertNotFound();
    $this->actingAs($ownerB, 'sanctum')->postJson(establishmentApi($b, "/orders/{$ctx['orderId']}/accept"))->assertNotFound();
});
