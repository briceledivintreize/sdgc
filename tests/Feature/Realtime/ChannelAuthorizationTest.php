<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Ordering\Events\OrderBroadcast;
use App\Support\Realtime\Realtime;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/*
| Canaux temps réel privés — cahier §15.3 (« le client ne doit écouter que sa commande ;
| un employé que les établissements et postes autorisés ») ; docs/09 R97, R99.
*/

beforeEach(function (): void {
    useReverbBroadcaster();
    // Seule l'autorisation est testée ici : aucune diffusion réelle vers le réseau.
    Event::fake([OrderBroadcast::class]);
});

function channelAuth(string $channel): array
{
    return ['socket_id' => '1234.5678', 'channel_name' => 'private-'.$channel];
}

it('autorise le canal des commandes au personnel ayant orders.view, et à lui seul', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $channel = "establishment.{$establishment->id}.orders";

    $this->actingAs($owner, 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth($channel))
        ->assertOk()
        ->assertJsonStructure(['auth']);
    expect($this->actingAs($owner, 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth($channel))->json('auth'))
        ->toStartWith('test-key:');

    $this->actingAs(memberOf($establishment, SystemRole::Waiter), 'sanctum')
        ->postJson(api('/broadcasting/auth'), channelAuth($channel))->assertOk();
    $this->actingAs(memberOf($establishment, SystemRole::StockManager), 'sanctum')
        ->postJson(api('/broadcasting/auth'), channelAuth($channel))->assertForbidden();
});

it('refuse le canal d’un autre établissement (scénario 11)', function (): void {
    [$ownerA] = ownerWithEstablishment('A');
    [, $b] = ownerWithEstablishment('B');

    $this->actingAs($ownerA, 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth("establishment.{$b->id}.orders"))->assertForbidden();
    $this->actingAs($ownerA, 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth('establishment.pas-un-uuid.orders'))->assertForbidden();
});

it('n’autorise le canal d’un poste qu’au personnel qui y a accès (R97)', function (): void {
    $ctx = multiStationOrder();
    $e = $ctx['establishment'];
    $cook = memberOf($e, SystemRole::Kitchen);
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($e, "/kds/stations/{$ctx['kitchenId']}/members"), ['user_ids' => [$cook->id]])->assertOk();

    $kitchen = "establishment.{$e->id}.station.{$ctx['kitchenId']}";
    $bar = "establishment.{$e->id}.station.{$ctx['barId']}";

    $this->actingAs($cook, 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth($kitchen))->assertOk();
    $this->actingAs($cook, 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth($bar))->assertForbidden();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth($bar))->assertOk();
    $this->actingAs(memberOf($e, SystemRole::Bar), 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth($bar))->assertForbidden();
});

it('refuse tout canal aux visiteurs non connectés et les canaux non déclarés', function (): void {
    $ctx = multiStationOrder();

    app('auth')->forgetGuards();
    $this->postJson(api('/broadcasting/auth'), channelAuth("establishment.{$ctx['establishment']->id}.orders"))->assertUnauthorized();
    // Le canal de suivi n'est jamais autorisé par la session du personnel.
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(api('/broadcasting/auth'), channelAuth("tracking.{$ctx['orderId']}"))->assertForbidden();
});

it('autorise le suivi en direct au seul détenteur du jeton de suivi', function (): void {
    $ctx = multiStationOrder();
    $path = api("/public/orders/{$ctx['trackingToken']}/realtime-auth");

    $this->postJson($path, channelAuth("tracking.{$ctx['orderId']}"))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonStructure(['auth']);

    // Un autre canal, même valide, est refusé avec ce jeton.
    $this->postJson($path, channelAuth("establishment.{$ctx['establishment']->id}.orders"))->assertForbidden();
    $this->postJson($path, channelAuth('tracking.'.Str::uuid()))->assertForbidden();
    $this->postJson($path, ['socket_id' => 'abc', 'channel_name' => 'private-tracking.'.$ctx['orderId']])->assertUnprocessable();
    $this->postJson(api('/public/orders/'.str_repeat('A', 43).'/realtime-auth'), channelAuth("tracking.{$ctx['orderId']}"))->assertNotFound();
});

it('le dit quand le temps réel n’est pas configuré', function (): void {
    $ctx = multiStationOrder();
    config(['broadcasting.default' => 'log']);
    app(BroadcastManager::class)->forgetDrivers();

    $this->postJson(api("/public/orders/{$ctx['trackingToken']}/realtime-auth"), channelAuth("tracking.{$ctx['orderId']}"))
        ->assertStatus(503)->assertJsonPath('code', 'realtime_unavailable');
    expect(Realtime::clientConfig())->toBeNull();
});

it('transmet au navigateur la clé publique et l’adresse, jamais le secret', function (): void {
    config([
        'platform.realtime' => ['key' => 'test-key', 'host' => 'ws.exemple.test', 'port' => 443, 'scheme' => 'https'],
    ]);

    expect(Realtime::clientConfig())->toBe(['key' => 'test-key', 'host' => 'ws.exemple.test', 'port' => 443, 'scheme' => 'https']);

    $html = $this->get('/pro')->assertOk()->getContent();
    expect($html)->toContain('ws.exemple.test')->not->toContain('test-secret');

    $client = $this->get('/q/'.str_repeat('A', 43))->getContent();
    expect($client)->toContain('ws.exemple.test')->not->toContain('test-secret');
});
