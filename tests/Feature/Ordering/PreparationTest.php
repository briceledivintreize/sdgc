<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Postes de préparation (KDS) — cahier §7.2, §7.4 ; docs/09-operations-temps-reel.md
| R93 à R97 ; scénarios 3 et 4.
*/

/** Attribue des membres à un poste via l'API réelle. */
function assignToStation(array $ctx, string $stationId, array $userIds): void
{
    test()->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/kds/stations/{$stationId}/members"), ['user_ids' => $userIds])
        ->assertOk();
}

it('suit le bar avant la cuisine : commande partiellement prête, puis prête (scénario 4)', function (): void {
    $ctx = multiStationOrder();
    $tickets = acceptOrder($ctx);
    $barman = memberOf($ctx['establishment'], SystemRole::Bar);
    $cook = memberOf($ctx['establishment'], SystemRole::Kitchen);
    assignToStation($ctx, $ctx['barId'], [$barman->id]);
    assignToStation($ctx, $ctx['kitchenId'], [$cook->id]);
    $e = $ctx['establishment'];

    $this->actingAs($cook, 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$tickets['Cuisine']['id']}/start"))
        ->assertOk()
        ->assertJsonPath('data.status', 'in_preparation')
        ->assertJsonPath('data.order.status', 'in_preparation');

    $this->actingAs($barman, 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$tickets['Bar']['id']}/ready"))
        ->assertOk()
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonPath('data.order.status', 'partially_ready');

    // Le client voit l'état de chaque ligne (R107).
    $tracking = $this->getJson(api("/public/orders/{$ctx['trackingToken']}"))->assertOk();
    expect($tracking->json('data.status'))->toBe('partially_ready')
        ->and(collect($tracking->json('data.items'))->mapWithKeys(fn (array $i): array => [$i['name']['fr'] => $i['status']])->all())
        ->toBe(['Poulet DG' => 'in_preparation', 'Mojito' => 'ready']);

    $this->actingAs($cook, 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$tickets['Cuisine']['id']}/ready"))
        ->assertOk()
        ->assertJsonPath('data.order.status', 'ready');

    $order = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/orders/{$ctx['orderId']}"))->json('data');
    expect($order['ready_at'])->not->toBeNull()
        ->and(collect($order['history'])->pluck('to_status')->all())
        ->toBe(['submitted', 'accepted', 'in_preparation', 'partially_ready', 'ready']);
});

it('marque une ligne prête sans le reste du ticket (traitement partiel)', function (): void {
    $ctx = readyToOrder();
    $other = test()->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($ctx['establishment'], '/products'), productPayload($ctx['categoryId'], [
        'name' => ['fr' => 'Ndolé'], 'base_price' => '5000',
    ]))->assertCreated()->json('data');
    $this->actingAs($ctx['owner'], 'sanctum')->putJson(establishmentApi($ctx['establishment'], "/products/{$other['id']}/availability"), ['status' => 'available'])->assertOk();
    $token = asCustomer($ctx['cookie'])->postJson(api('/public/orders'), [
        'items' => [orderLine($ctx['product']), ['product_id' => $other['id'], 'quantity' => 1, 'option_ids' => []]],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.tracking_token');
    $ctx['orderId'] = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders'))->json('data.0.id');
    $ticket = acceptOrder($ctx)['Cuisine'];
    $e = $ctx['establishment'];

    $detail = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/orders/{$ctx['orderId']}"))->json('data');
    $ndole = collect($detail['items'])->firstWhere('name.fr', 'Ndolé')['id'];

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$ticket['id']}/items/{$ndole}/ready"))
        ->assertOk()
        ->assertJsonPath('data.status', 'in_preparation')
        ->assertJsonPath('data.order.status', 'partially_ready');

    // Répéter l'action ne change rien et ne produit pas d'erreur (double appui, nouvel essai).
    $before = DB::table('orders')->where('id', $ctx['orderId'])->value('version');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$ticket['id']}/items/{$ndole}/ready"))->assertOk();
    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('version'))->toBe($before);

    $this->getJson(api("/public/orders/{$token}"))->assertJsonPath('data.status', 'partially_ready');

    // Une ligne d'un autre ticket ou inconnue : 404.
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($e, "/kds/tickets/{$ticket['id']}/items/".Str::uuid().'/ready'))->assertNotFound();
});

it('limite chaque employé aux postes qui lui sont attribués (R97)', function (): void {
    $ctx = multiStationOrder();
    $tickets = acceptOrder($ctx);
    $cook = memberOf($ctx['establishment'], SystemRole::Kitchen);
    assignToStation($ctx, $ctx['kitchenId'], [$cook->id]);
    $e = $ctx['establishment'];

    $this->actingAs($cook, 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$ctx['kitchenId']}/tickets"))
        ->assertOk()->assertJsonCount(1, 'data.active')->assertJsonPath('meta.can_operate', true);
    $this->actingAs($cook, 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$ctx['barId']}/tickets"))->assertForbidden();
    $this->actingAs($cook, 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$tickets['Bar']['id']}/ready"))->assertForbidden();

    // La liste des postes ne montre que le sien.
    $this->actingAs($cook, 'sanctum')->getJson(establishmentApi($e, '/kds/stations'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ctx['kitchenId'])
        ->assertJsonPath('meta.all_stations', false)
        ->assertJsonMissingPath('data.0.member_ids');

    // Sans attribution : aucun poste.
    $other = memberOf($e, SystemRole::Kitchen);
    $this->actingAs($other, 'sanctum')->getJson(establishmentApi($e, '/kds/stations'))->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($other, 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$ctx['kitchenId']}/tickets"))->assertForbidden();
});

it('permet au responsable de salle de voir tous les postes sans y agir', function (): void {
    $ctx = multiStationOrder();
    $tickets = acceptOrder($ctx);
    $floor = memberOf($ctx['establishment'], SystemRole::FloorManager);
    $e = $ctx['establishment'];

    $this->actingAs($floor, 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$ctx['barId']}/tickets"))
        ->assertOk()->assertJsonPath('meta.can_operate', false);
    $this->actingAs($floor, 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$tickets['Bar']['id']}/start"))->assertForbidden();
    $this->actingAs($floor, 'sanctum')->getJson(establishmentApi($e, '/kds/stations'))
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.all_stations', true);
});

it('montre au poste les lignes, options, remarques, table et priorité, urgentes en premier', function (): void {
    $ctx = multiStationOrder();
    $tickets = acceptOrder($ctx);
    $e = $ctx['establishment'];

    $ticket = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$ctx['kitchenId']}/tickets"))
        ->assertOk()
        ->json('data.active.0');

    expect($ticket['id'])->toBe($tickets['Cuisine']['id'])
        ->and($ticket['order']['number'])->toBe('001')
        ->and($ticket['order']['table'])->toMatchArray(['name' => '08', 'area' => 'Salle principale'])
        ->and($ticket['order']['customer_note'])->toBe('Anniversaire')
        ->and($ticket['items'])->toHaveCount(1)
        ->and($ticket['items'][0])->toMatchArray(['quantity' => 1, 'note' => 'Sans piment', 'status' => 'pending'])
        ->and($ticket['items'][0]['options'][0]['name']['fr'])->toBe('Plantain')
        ->and($ticket['items'][0])->not->toHaveKey('unit_price');

    // Un ticket prêt passe dans l'historique récent du poste.
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$tickets['Cuisine']['id']}/ready"))->assertOk();
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$ctx['kitchenId']}/tickets"))
        ->assertJsonCount(0, 'data.active')
        ->assertJsonPath('data.recent.0.id', $tickets['Cuisine']['id'])
        ->assertJsonPath('data.recent.0.status', 'ready');
});

it('refuse d’agir sur une ligne annulée ou une commande annulée', function (): void {
    $ctx = multiStationOrder();
    $tickets = acceptOrder($ctx);
    $e = $ctx['establishment'];
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/cancel"), ['reason' => 'Client parti'])->assertOk();

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$tickets['Bar']['id']}/start"))->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
    $item = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$ctx['barId']}/tickets"))->json('data.recent.0.items.0.id');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$tickets['Bar']['id']}/items/{$item}/ready"))
        ->assertStatus(409)->assertJsonPath('code', 'item_cancelled');
});

it('répond 404 pour un poste ou un ticket inconnus', function (): void {
    $ctx = multiStationOrder();
    $e = $ctx['establishment'];
    $uuid = (string) Str::uuid();

    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$uuid}/tickets"))->assertNotFound();
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/kds/stations/pas-un-uuid/tickets'))->assertNotFound();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$uuid}/start"))->assertNotFound();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/kds/tickets/pas-un-uuid/start'))->assertNotFound();
});
