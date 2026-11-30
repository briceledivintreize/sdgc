<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Ordering\Events\OrderBroadcast;
use App\Support\Realtime\Channels;
use App\Support\Realtime\RealtimeEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/*
| Service à table — cahier §5.2, §7.2, §7.5 ; docs/10-salle-livraison.md R109 à R118,
| R124, R127 ; scénario 5 (boissons puis plats).
*/

/** Commande multi-postes acceptée, avec un serveur et les tickets par poste. */
function servedContext(): array
{
    $ctx = multiStationOrder();
    $ctx['tickets'] = acceptOrder($ctx);
    $ctx['waiter'] = memberOf($ctx['establishment'], SystemRole::Waiter);

    return $ctx;
}

function kdsReady(array $ctx, string $station): void
{
    test()->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/kds/tickets/{$ctx['tickets'][$station]['id']}/ready"))
        ->assertOk();
}

it('sert les boissons puis les plats, avec un suivi des lignes cohérent (scénario 5)', function (): void {
    $ctx = servedContext();
    $e = $ctx['establishment'];
    kdsReady($ctx, 'Bar');

    // L'écran Service montre la commande, table et zone en évidence, avec ses seules lignes prêtes.
    $service = $this->actingAs($ctx['waiter'], 'sanctum')->getJson(establishmentApi($e, '/service/orders'))->assertOk();
    $row = $service->json('data.to_serve.0');
    expect($row['number'])->toBe('001')
        ->and($row['table'])->toMatchArray(['name' => '08', 'area' => 'Salle principale'])
        ->and(collect($row['ready_items'])->pluck('name.fr')->all())->toBe(['Mojito'])
        ->and(collect($row['ready_items'])->first()['station_name'])->toBe('Bar')
        ->and(collect($row['other_items'])->pluck('status')->all())->toBe(['pending']);

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))
        ->assertOk()
        ->assertJsonPath('data.status', 'partially_delivered')
        ->assertJsonPath('data.assignment.user_id', $ctx['waiter']->id);

    $tracking = $this->getJson(api("/public/orders/{$ctx['trackingToken']}"))->json('data');
    expect($tracking['status'])->toBe('partially_delivered')
        ->and(collect($tracking['items'])->mapWithKeys(fn (array $i): array => [$i['name']['fr'] => $i['status']])->all())
        ->toBe(['Poulet DG' => 'pending', 'Mojito' => 'delivered']);

    // La cuisine continue après le service des boissons.
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($e, "/kds/tickets/{$ctx['tickets']['Cuisine']['id']}/start"))
        ->assertOk()->assertJsonPath('data.order.status', 'partially_delivered');
    kdsReady($ctx, 'Cuisine');

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))
        ->assertOk()
        ->assertJsonPath('data.status', 'delivered');

    $service = $this->actingAs($ctx['waiter'], 'sanctum')->getJson(establishmentApi($e, '/service/orders'))->json('data');
    expect($service['to_serve'])->toBe([])
        ->and($service['delivered'][0])->toMatchArray(['number' => '001', 'delivered_by' => $ctx['waiter']->name]);

    $history = collect($this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/orders/{$ctx['orderId']}"))->json('data.history'));
    expect($history->where('kind', 'items_delivered')->count())->toBe(2)
        ->and($history->where('kind', 'status_changed')->pluck('to_status')->all())
        ->toBe(['submitted', 'accepted', 'partially_ready', 'partially_delivered', 'delivered']);
});

it('ne déclare jamais « servie » une commande simplement prête (R114)', function (): void {
    $ctx = servedContext();
    kdsReady($ctx, 'Bar');
    kdsReady($ctx, 'Cuisine');

    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('status'))->toBe('ready')
        ->and(DB::table('order_items')->where('order_id', $ctx['orderId'])->where('status', 'delivered')->count())->toBe(0);
});

it('ne confirme que des lignes prêtes, et sans effet de bord à la répétition (R113, R115)', function (): void {
    $ctx = servedContext();
    $e = $ctx['establishment'];
    $items = collect($this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/orders/{$ctx['orderId']}"))->json('data.items'));
    $mojito = $items->firstWhere('name.fr', 'Mojito')['id'];
    $poulet = $items->firstWhere('name.fr', 'Poulet DG')['id'];

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))
        ->assertStatus(409)->assertJsonPath('code', 'nothing_to_serve');

    kdsReady($ctx, 'Bar');
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"), ['item_ids' => [$poulet]])
        ->assertStatus(409)->assertJsonPath('code', 'item_not_ready')->assertJsonPath('context.item_ids', [$poulet]);
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"), ['item_ids' => [(string) Str::uuid()]])
        ->assertNotFound();

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"), ['item_ids' => [$mojito]])->assertOk();
    $version = DB::table('orders')->where('id', $ctx['orderId'])->value('version');
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"), ['item_ids' => [$mojito]])->assertOk();
    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('version'))->toBe($version);
});

it('affecte une commande à un serveur, avec les bonnes permissions (R111)', function (): void {
    $ctx = servedContext();
    $e = $ctx['establishment'];
    $floor = memberOf($e, SystemRole::FloorManager);
    $other = memberOf($e, SystemRole::Waiter);
    $stock = memberOf($e, SystemRole::StockManager);

    $this->actingAs($floor, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/assign"), ['user_id' => $ctx['waiter']->id])
        ->assertOk()
        ->assertJsonPath('data.assignment.name', $ctx['waiter']->name);

    // Un serveur ne peut affecter que lui-même.
    $this->actingAs($other, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/assign"), ['user_id' => $ctx['waiter']->id])
        ->assertForbidden();
    $this->actingAs($other, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/assign"))
        ->assertOk()->assertJsonPath('data.assignment.user_id', $other->id);

    // L'ancienne affectation reste dans l'historique ; une seule est active.
    expect(DB::table('delivery_assignments')->where('order_id', $ctx['orderId'])->pluck('status')->sort()->values()->all())
        ->toBe(['assigned', 'released']);

    $this->actingAs($floor, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/assign"), ['user_id' => $stock->id])
        ->assertUnprocessable()->assertJsonPath('code', 'delivery_assignee_invalid');

    // Le serveur affecté par un autre est notifié.
    expect(DB::table('notifications')->where('recipient_user_id', $ctx['waiter']->id)->where('type', 'delivery_assigned')->count())->toBe(1);

    // Le tableau des commandes montre le serveur assigné (§7.3).
    $this->actingAs($floor, 'sanctum')->getJson(establishmentApi($e, '/orders/board'))
        ->assertJsonPath('data.active.0.assignment.name', $other->name);
});

it('prend en charge une commande prête : « en cours de service » (R112)', function (): void {
    $ctx = servedContext();
    $e = $ctx['establishment'];

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/pick-up"))
        ->assertStatus(409)->assertJsonPath('code', 'nothing_to_serve');

    kdsReady($ctx, 'Bar');
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/pick-up"))
        ->assertOk()
        ->assertJsonPath('data.status', 'partially_ready')
        ->assertJsonPath('data.assignment.status', 'picked_up');

    kdsReady($ctx, 'Cuisine');
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/pick-up"))
        ->assertOk()->assertJsonPath('data.status', 'out_for_delivery');
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))
        ->assertOk()->assertJsonPath('data.status', 'delivered');
});

it('réserve le service au personnel de salle', function (): void {
    $ctx = servedContext();
    $e = $ctx['establishment'];
    kdsReady($ctx, 'Bar');
    $cook = memberOf($e, SystemRole::Kitchen);

    $this->actingAs($cook, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))->assertForbidden();
    $this->actingAs($cook, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/assign"))->assertForbidden();
    $this->actingAs(memberOf($e, SystemRole::StockManager), 'sanctum')->getJson(establishmentApi($e, '/service/orders'))->assertForbidden();
    $this->actingAs($cook, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/issues"), ['kind' => 'missing'])->assertForbidden();
});

it('refuse de servir une commande en attente ou pas encore acceptée', function (): void {
    $ctx = multiStationOrder();
    $waiter = memberOf($ctx['establishment'], SystemRole::Waiter);
    $e = $ctx['establishment'];

    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/assign"))
        ->assertStatus(409)->assertJsonPath('code', 'order_not_serviceable');

    acceptOrder($ctx);
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/hold"), ['reason' => 'Attente'])->assertOk();
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))
        ->assertStatus(409)->assertJsonPath('code', 'order_on_hold');
});

it('ne libère pas la table à la livraison, et refuse la clôture tant qu’une commande est en cours ou impayée (R116, R127, R143)', function (): void {
    $ctx = servedContext();
    $e = $ctx['establishment'];
    $sessionId = DB::table('orders')->where('id', $ctx['orderId'])->value('table_session_id');

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/table-sessions/{$sessionId}/close"))
        ->assertStatus(409)->assertJsonPath('code', 'session_has_active_orders')->assertJsonPath('context.active_orders', 1);

    kdsReady($ctx, 'Bar');
    kdsReady($ctx, 'Cuisine');
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))->assertOk();

    expect(DB::table('service_tables')->where('id', $ctx['tableId'])->value('status'))->toBe('occupied');

    // Phase 7 (R143) : servie n'est pas payée ; la table ne se clôture qu'une fois l'addition réglée.
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/table-sessions/{$sessionId}/close"))
        ->assertStatus(409)->assertJsonPath('code', 'session_has_unpaid_balance');
    $invoice = $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/invoices'), ['table_session_id' => $sessionId])
        ->assertCreated()->json('data');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/invoices/{$invoice['id']}/payments"), [
        'amount' => $invoice['balance']['decimal'], 'method' => 'card', 'reference' => 'TPE-0001',
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->assertJsonPath('data.status', 'paid');

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/table-sessions/{$sessionId}/close"))->assertOk();
    expect(DB::table('service_tables')->where('id', $ctx['tableId'])->value('status'))->toBe('available');
});

it('signale un article manquant, le montre au poste et le résout, avec traçabilité (R117, R118)', function (): void {
    $ctx = servedContext();
    $e = $ctx['establishment'];
    $barman = memberOf($e, SystemRole::Bar);
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($e, "/kds/stations/{$ctx['barId']}/members"), ['user_ids' => [$barman->id]])->assertOk();
    kdsReady($ctx, 'Bar');
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))->assertOk();
    $mojito = collect($this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/orders/{$ctx['orderId']}"))->json('data.items'))
        ->firstWhere('name.fr', 'Mojito')['id'];

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/issues"), ['kind' => 'absent'])
        ->assertUnprocessable()->assertJsonValidationErrors('kind');

    $detail = $this->actingAs($ctx['waiter'], 'sanctum')
        ->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/issues"), ['kind' => 'missing', 'item_id' => $mojito, 'note' => 'Un seul mojito servi sur deux'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'partially_delivered')
        ->assertJsonPath('data.open_issues', 1)
        ->json('data');
    $issue = $detail['issues'][0];
    expect($issue)->toMatchArray(['kind' => 'missing', 'item_id' => $mojito, 'status' => 'open', 'reported_by' => $ctx['waiter']->name]);

    // Visible sur l'écran Service et au poste du bar ; notifié au gérant et au barman.
    $this->actingAs($ctx['waiter'], 'sanctum')->getJson(establishmentApi($e, '/service/orders'))
        ->assertJsonPath('data.to_serve.0.issues.0.kind', 'missing');
    $bar = $this->actingAs($barman, 'sanctum')->getJson(establishmentApi($e, "/kds/stations/{$ctx['barId']}/tickets"))->json('data.recent.0');
    expect($bar['issues'][0]['note'])->toBe('Un seul mojito servi sur deux');
    expect(DB::table('notifications')->where('type', 'order_issue')->pluck('recipient_user_id')->all())
        ->toContain($ctx['owner']->id, $barman->id)
        ->not->toContain($ctx['waiter']->id);

    $this->actingAs($barman, 'sanctum')->postJson(establishmentApi($e, "/order-issues/{$issue['id']}/resolve"))->assertForbidden();
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/order-issues/{$issue['id']}/resolve"), ['note' => 'Mojito resservi'])
        ->assertOk()
        ->assertJsonPath('data.open_issues', 0)
        ->assertJsonPath('data.issues.0.resolution_note', 'Mojito resservi');

    $kinds = collect($this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/orders/{$ctx['orderId']}"))->json('data.history'))->pluck('kind');
    expect($kinds)->toContain('issue_reported', 'issue_resolved');
});

it('notifie les lignes prêtes au serveur affecté, sinon au responsable de table, sinon à la salle (R124)', function (): void {
    $ctx = servedContext();
    $e = $ctx['establishment'];
    kdsReady($ctx, 'Bar');

    // Sans affectation ni responsable : tout le personnel de salle (delivery.confirm).
    $recipients = DB::table('notifications')->where('type', 'order_ready')->pluck('recipient_user_id')->all();
    expect($recipients)->toContain($ctx['waiter']->id, $ctx['owner']->id);

    DB::table('notifications')->delete();
    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/assign"))->assertOk();
    kdsReady($ctx, 'Cuisine');
    expect(DB::table('notifications')->where('type', 'order_ready')->pluck('recipient_user_id')->all())->toBe([$ctx['waiter']->id]);
});

it('diffuse la livraison au tableau, à la salle, aux postes et au client (§15.3)', function (): void {
    $ctx = servedContext();
    kdsReady($ctx, 'Bar');
    Event::fake([OrderBroadcast::class, RealtimeEvent::class]);

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/deliver"))->assertOk();

    Event::assertDispatched(OrderBroadcast::class, fn (OrderBroadcast $e): bool => $e->name === 'OrderDelivered'
        && in_array(Channels::floor($ctx['establishment']->id), $e->channels, true));
    Event::assertDispatched(OrderBroadcast::class, fn (OrderBroadcast $e): bool => $e->channels === [Channels::tracking($ctx['orderId'])]
        && $e->payload['status'] === 'partially_delivered');
});
