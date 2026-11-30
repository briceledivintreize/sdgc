<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Support\Realtime\Channels;
use App\Support\Realtime\RealtimeEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Chat client ↔ établissement — cahier §8.3, §15.2 ; docs/13-chat-stocks-analytics.md
| R157 à R163.
*/

/** Commande passée par le client, avec un serveur ; renvoie aussi son jeton de suivi. */
function chatContext(): array
{
    $ctx = multiStationOrder();
    $ctx['waiter'] = memberOf($ctx['establishment'], SystemRole::Waiter);

    return $ctx;
}

function customerSays(array $ctx, string $body): TestResponse
{
    app('auth')->forgetGuards();

    return test()->postJson(api("/public/orders/{$ctx['trackingToken']}/messages"), ['body' => $body]);
}

it('relie client et personnel autour d’une commande, avec lecture et notification (R157 à R159)', function (): void {
    $ctx = chatContext();
    $e = $ctx['establishment'];
    Event::fake([RealtimeEvent::class]);

    // Avant tout message : conversation vide, ouverte.
    $this->getJson(api("/public/orders/{$ctx['trackingToken']}/messages"))->assertOk()
        ->assertJsonPath('data.status', 'open')->assertJsonCount(0, 'data.messages');

    customerSays($ctx, '  Pouvez-vous ajouter des serviettes ?  ')->assertCreated()
        ->assertJsonPath('data.messages.0.body', 'Pouvez-vous ajouter des serviettes ?')
        ->assertJsonPath('data.messages.0.sender_type', 'customer');

    Event::assertDispatched(RealtimeEvent::class, fn (RealtimeEvent $ev): bool => $ev->name === 'CustomerMessageReceived'
        && $ev->channels === [Channels::floor($e->id)]);
    expect(DB::table('notifications')->where('type', 'customer_message')->pluck('recipient_user_id')->all())
        ->toContain($ctx['waiter']->id)->toContain($ctx['owner']->id);

    // Le personnel voit la conversation non lue, avec le numéro de commande et la table.
    $list = $this->actingAs($ctx['waiter'], 'sanctum')->getJson(establishmentApi($e, '/conversations'))
        ->assertOk()->assertJsonPath('meta.unread', 1)->json('data');
    expect($list[0])->toMatchArray(['status' => 'open', 'unread' => 1, 'order_id' => $ctx['orderId']])
        ->and($list[0]['table']['name'])->toBe('08')
        ->and($list[0]['last_message']['sender_type'])->toBe('customer');

    // Ouvrir vaut lecture ; répondre ajoute un message signé.
    $this->actingAs($ctx['waiter'], 'sanctum')->getJson(establishmentApi($e, "/conversations/{$list[0]['id']}"))
        ->assertOk()->assertJsonPath('data.messages.0.read_at', fn ($v): bool => is_string($v));
    $this->actingAs($ctx['waiter'], 'sanctum')->getJson(establishmentApi($e, '/conversations'))->assertJsonPath('meta.unread', 0);
    $this->actingAs($ctx['waiter'], 'sanctum')
        ->postJson(establishmentApi($e, "/conversations/{$list[0]['id']}/messages"), ['body' => 'Tout de suite.'])
        ->assertCreated()->assertJsonPath('data.messages.1.author', $ctx['waiter']->name);
    Event::assertDispatched(RealtimeEvent::class, fn (RealtimeEvent $ev): bool => $ev->name === 'ConversationUpdated'
        && in_array(Channels::tracking($ctx['orderId']), $ev->channels, true));

    // Le client ne voit que le prénom, et sa lecture marque la réponse comme lue.
    app('auth')->forgetGuards();
    $seen = $this->getJson(api("/public/orders/{$ctx['trackingToken']}/messages"))->assertOk()->json('data.messages');
    expect($seen[1]['author'])->toBe(Str::of($ctx['waiter']->name)->explode(' ')->first())
        ->and(DB::table('messages')->where('sender_type', 'staff')->value('read_at'))->not->toBeNull();
});

it('ne modifie jamais la commande et ne parle qu’à son jeton (R162, isolation)', function (): void {
    $ctx = chatContext();
    $other = chatContext();
    $version = DB::table('orders')->where('id', $ctx['orderId'])->value('version');

    customerSays($ctx, 'Annulez ma commande')->assertCreated();

    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('version'))->toBe($version)
        ->and(DB::table('orders')->where('id', $ctx['orderId'])->value('status'))->toBe('submitted');

    // Jeton inconnu : 404 ; l'autre commande ne voit rien de la première.
    $this->getJson(api('/public/orders/'.str_repeat('a', 43).'/messages'))->assertNotFound();
    $this->getJson(api("/public/orders/{$other['trackingToken']}/messages"))->assertJsonCount(0, 'data.messages');

    // Le personnel d'un autre établissement ne trouve pas la conversation.
    $id = DB::table('conversations')->where('order_id', $ctx['orderId'])->value('id');
    $this->actingAs($other['owner'], 'sanctum')->getJson(establishmentApi($other['establishment'], "/conversations/{$id}"))->assertNotFound();
    $this->actingAs($other['owner'], 'sanctum')->getJson(establishmentApi($other['establishment'], '/conversations'))->assertJsonCount(0, 'data');
});

it('valide le message et limite le débit, le volume et la durée (R160, R161)', function (): void {
    $ctx = chatContext();

    customerSays($ctx, '   ')->assertUnprocessable();
    customerSays($ctx, str_repeat('a', 501))->assertUnprocessable();

    // 30 messages par commande au plus.
    customerSays($ctx, 'Bonjour')->assertCreated();
    $conversation = DB::table('conversations')->where('order_id', $ctx['orderId'])->first();
    DB::table('messages')->insert(array_map(fn (int $i): array => [
        'id' => (string) Str::uuid7(), 'establishment_id' => $conversation->establishment_id, 'conversation_id' => $conversation->id,
        'sender_type' => 'customer', 'body' => "Message {$i}", 'created_at' => now(),
    ], range(1, 29)));
    customerSays($ctx, 'Encore un')->assertStatus(409)->assertJsonPath('code', 'conversation_limit');

    // Commande terminée depuis plus de 24 h : plus de message.
    $finished = chatContext();
    DB::table('orders')->where('id', $finished['orderId'])->update(['status' => 'cancelled', 'cancelled_at' => now()->subHours(25)]);
    customerSays($finished, 'Bonjour')->assertStatus(409)->assertJsonPath('code', 'conversation_closed');
});

it('limite à cinq messages par minute et par commande (R160)', function (): void {
    $ctx = chatContext();

    foreach (range(1, 5) as $i) {
        customerSays($ctx, "Message {$i}")->assertCreated();
    }

    customerSays($ctx, 'Message 6')->assertTooManyRequests();
});

it('laisse le personnel clore puis rouvrir l’échange (R161)', function (): void {
    $ctx = chatContext();
    $e = $ctx['establishment'];
    customerSays($ctx, 'Bonjour')->assertCreated();
    $id = DB::table('conversations')->where('order_id', $ctx['orderId'])->value('id');

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/conversations/{$id}/close"))
        ->assertOk()->assertJsonPath('data.status', 'closed');
    customerSays($ctx, 'Encore là ?')->assertStatus(409)->assertJsonPath('code', 'conversation_closed');
    $this->getJson(api("/public/orders/{$ctx['trackingToken']}/messages"))->assertJsonPath('data.status', 'closed');

    $this->actingAs($ctx['waiter'], 'sanctum')->postJson(establishmentApi($e, "/conversations/{$id}/reopen"))
        ->assertOk()->assertJsonPath('data.status', 'open');
    customerSays($ctx, 'Merci')->assertCreated();

    expect(DB::table('sync_events')->where('event_type', 'ConversationClosed')->count())->toBe(1);
});

it('réserve la messagerie au personnel autorisé (messages.handle)', function (): void {
    $ctx = chatContext();
    $e = $ctx['establishment'];
    customerSays($ctx, 'Bonjour')->assertCreated();
    $id = DB::table('conversations')->value('id');

    foreach ([SystemRole::Cashier, SystemRole::Kitchen, SystemRole::StockManager] as $role) {
        $member = memberOf($e, $role);
        $this->actingAs($member, 'sanctum')->getJson(establishmentApi($e, '/conversations'))->assertForbidden();
        $this->actingAs($member, 'sanctum')->postJson(establishmentApi($e, "/conversations/{$id}/messages"), ['body' => 'x'])->assertForbidden();
    }

    expect(DB::table('notifications')->where('type', 'customer_message')->count())->toBe(2);
});
