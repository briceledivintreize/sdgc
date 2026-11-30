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
| Demandes des clients — décision D5 ; cahier §4.2 points 11 et 13, §15.2 ;
| docs/10-salle-livraison.md R119 à R123, R126 ; scénario 12.
*/

it('fait apparaître une demande d’addition sur l’écran de salle (scénario 12)', function (): void {
    $ctx = readyToOrder();
    $waiter = memberOf($ctx['establishment'], SystemRole::Waiter);
    Event::fake([RealtimeEvent::class, OrderBroadcast::class]);

    $created = asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'bill', 'note' => 'Deux additions séparées'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'bill')
        ->assertJsonPath('data.status', 'open')
        ->json('data');

    // R120 : un nouvel appui renvoie la même demande.
    asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'bill'])
        ->assertOk()->assertJsonPath('data.id', $created['id']);
    expect(DB::table('service_requests')->count())->toBe(1);

    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/service-requests'))
        ->assertOk()
        ->assertJsonPath('data.pending.0.id', $created['id'])
        ->assertJsonPath('data.pending.0.table.name', '08')
        ->assertJsonPath('data.pending.0.table.area', 'Salle principale')
        ->assertJsonPath('data.pending.0.note', 'Deux additions séparées');

    $overview = collect($this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/floor/overview'))->json('data.0.tables'));
    expect($overview->firstWhere('display_name', '08')['requests'][0]['type'])->toBe('bill');

    // Diffusée à la salle et au téléphone du client ; notifiée au personnel concerné.
    Event::assertDispatched(RealtimeEvent::class, fn (RealtimeEvent $e): bool => $e->name === 'CustomerRequestReceived'
        && in_array(Channels::floor($ctx['establishment']->id), $e->channels, true));
    expect(DB::table('notifications')->where('type', 'service_request')->pluck('recipient_user_id')->all())
        ->toContain($waiter->id, $ctx['owner']->id);
});

it('prend en charge puis traite une demande ; le client en voit l’état (R122)', function (): void {
    $ctx = readyToOrder();
    $waiter = memberOf($ctx['establishment'], SystemRole::Waiter);
    $id = asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'call_waiter'])->assertCreated()->json('data.id');
    $e = $ctx['establishment'];

    $this->actingAs(memberOf($e, SystemRole::Kitchen), 'sanctum')
        ->postJson(establishmentApi($e, "/service-requests/{$id}/acknowledge"))->assertForbidden();

    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, "/service-requests/{$id}/acknowledge"))
        ->assertOk()->assertJsonPath('data.status', 'acknowledged');
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, "/service-requests/{$id}/acknowledge"))->assertOk();

    asCustomer($ctx['cookie'])->getJson(api('/public/service-requests'))
        ->assertOk()
        ->assertJsonPath('data.0.status', 'acknowledged')
        ->assertJsonPath('meta.call_waiter_enabled', true);

    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, "/service-requests/{$id}/resolve"))
        ->assertOk()->assertJsonPath('data.status', 'resolved');

    $staff = $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($e, '/service-requests'))->json('data');
    expect($staff['pending'])->toBe([])->and($staff['recent'][0]['resolved_by'])->toBe($waiter->name);

    // Une fois traitée, le client peut appeler de nouveau.
    asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'call_waiter'])->assertCreated();
});

it('respecte les fonctions désactivées par l’établissement (R121)', function (): void {
    $ctx = readyToOrder();
    $this->actingAs($ctx['owner'], 'sanctum')->patchJson(establishmentApi($ctx['establishment'], '/settings'), [
        'service' => ['bill_request_enabled' => false],
    ])->assertOk()->assertJsonPath('data.service.bill_request_enabled', false);

    asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'bill'])
        ->assertStatus(409)->assertJsonPath('code', 'service_request_disabled');
    asCustomer($ctx['cookie'])->getJson(api('/public/service-requests'))
        ->assertJsonPath('meta.bill_request_enabled', false)
        ->assertJsonPath('meta.call_waiter_enabled', true);
});

it('valide la demande et exige une session client', function (): void {
    $ctx = readyToOrder();

    asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'massage'])
        ->assertUnprocessable()->assertJsonValidationErrors('type');
    asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'call_waiter', 'note' => str_repeat('a', 201)])
        ->assertUnprocessable()->assertJsonValidationErrors('note');
    asCustomer('session-inconnue')->postJson(api('/public/service-requests'), ['type' => 'call_waiter'])->assertUnauthorized();
});

it('annule les demandes en cours à la clôture de la table (R123)', function (): void {
    $ctx = readyToOrder();
    $e = $ctx['establishment'];
    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $id = asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'bill'])->assertCreated()->json('data.id');
    $orderId = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/orders'))->json('data.0.id');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$orderId}/reject"), ['reason' => 'Fermeture'])->assertOk();
    $sessionId = DB::table('orders')->where('id', $orderId)->value('table_session_id');

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/table-sessions/{$sessionId}/close"))->assertOk();

    expect(DB::table('service_requests')->where('id', $id)->value('status'))->toBe('cancelled');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/service-requests/{$id}/acknowledge"))
        ->assertStatus(409)->assertJsonPath('code', 'service_request_closed');
});

it('n’autorise le canal d’une session client qu’à cette session', function (): void {
    useReverbBroadcaster();
    Event::fake([OrderBroadcast::class, RealtimeEvent::class]);
    $ctx = readyToOrder();
    // Second appareil à la même table, scanné avant toute requête du premier.
    $other = customerCookie($ctx['qrToken']);
    $channel = asCustomer($ctx['cookie'])->getJson(api('/public/service-requests'))->json('meta.realtime_channel');

    asCustomer($ctx['cookie'])->postJson(api('/public/realtime-auth'), ['socket_id' => '1.2', 'channel_name' => "private-{$channel}"])
        ->assertOk()->assertJsonStructure(['auth']);
    asCustomer($other)->postJson(api('/public/realtime-auth'), ['socket_id' => '1.2', 'channel_name' => "private-{$channel}"])
        ->assertForbidden();
});

it('présente le plan de salle : statut, session, activité et demandes (R126)', function (): void {
    $ctx = multiStationOrder();
    $e = $ctx['establishment'];
    acceptOrder($ctx);
    asCustomer($ctx['cookie'])->postJson(api('/public/service-requests'), ['type' => 'call_waiter'])->assertCreated();

    $table = collect($this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/floor/overview'))->assertOk()->json('data.0.tables'))
        ->firstWhere('display_name', '08');

    expect($table['status'])->toBe('occupied')
        ->and($table['sessions'])->toHaveCount(1)
        ->and($table['activity'])->toBe(['active_orders' => 1, 'ready_items' => 0, 'open_issues' => 0])
        ->and($table['requests'][0]['type'])->toBe('call_waiter');

    $this->actingAs(memberOf($e, SystemRole::Kitchen), 'sanctum')->getJson(establishmentApi($e, '/floor/overview'))->assertForbidden();
});
