<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Messaging\Contracts\Notifier;
use App\Modules\Ordering\Events\OrderBroadcast;
use App\Support\Realtime\Channels;
use App\Support\Realtime\RealtimeEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/*
| Notifications dans l'application — cahier §8.1, §14.5 ; docs/10 R124, R125.
*/

it('ne montre à chacun que ses notifications, avec le nombre de non lues', function (): void {
    [$owner, $e] = ownerWithEstablishment();
    $waiter = memberOf($e, SystemRole::Waiter);
    $notifier = app(Notifier::class);
    $notifier->notifyUsers($e->organization_id, $e->id, [$waiter->id], 'order_ready', ['number' => '001']);
    $notifier->notifyUsers($e->organization_id, $e->id, [$waiter->id, $owner->id], 'service_request', ['type' => 'bill']);

    $list = $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($e, '/notifications'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.unread', 2)
        ->json('data');

    $ownerFirst = DB::table('notifications')->where('recipient_user_id', $owner->id)->value('id');
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, "/notifications/{$ownerFirst}/read"))->assertNotFound();
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, '/notifications/'.Str::uuid().'/read'))->assertNotFound();

    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, "/notifications/{$list[0]['id']}/read"))->assertNoContent();
    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($e, '/notifications'))->assertJsonPath('meta.unread', 1);
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, '/notifications/read-all'))->assertNoContent();
    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($e, '/notifications'))->assertJsonPath('meta.unread', 0);
    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($e, '/notifications'))->assertJsonPath('meta.unread', 1);
});

it('ne notifie que des membres actifs, et diffuse sur le canal personnel (R125)', function (): void {
    [, $e] = ownerWithEstablishment();
    [, $b] = ownerWithEstablishment('B');
    $waiter = memberOf($e, SystemRole::Waiter);
    $stranger = memberOf($b, SystemRole::Waiter);
    Event::fake([RealtimeEvent::class]);

    app(Notifier::class)->notifyHolders($e->organization_id, $e->id, Permission::DeliveryConfirm, 'order_ready', ['number' => '001'], [$stranger->id]);

    expect(DB::table('notifications')->pluck('recipient_user_id')->all())->toContain($waiter->id)->not->toContain($stranger->id);
    Event::assertDispatched(RealtimeEvent::class, fn (RealtimeEvent $ev): bool => $ev->name === 'NotificationCreated'
        && $ev->channels === [Channels::user($waiter->id)]);
});

it('ne notifie rien quand l’opération est annulée', function (): void {
    [, $e] = ownerWithEstablishment();
    $waiter = memberOf($e, SystemRole::Waiter);

    try {
        DB::transaction(function () use ($e, $waiter): void {
            app(Notifier::class)->notifyUsers($e->organization_id, $e->id, [$waiter->id], 'order_ready', []);
            throw new RuntimeException('échec');
        });
    } catch (RuntimeException) {
        // attendu
    }

    expect(DB::table('notifications')->count())->toBe(0);
});

it('n’autorise le canal personnel qu’à son destinataire', function (): void {
    useReverbBroadcaster();
    Event::fake([OrderBroadcast::class, RealtimeEvent::class]);
    [$owner, $e] = ownerWithEstablishment();
    $waiter = memberOf($e, SystemRole::Waiter);

    $this->actingAs($waiter, 'sanctum')->postJson(api('/broadcasting/auth'), ['socket_id' => '1.2', 'channel_name' => 'private-user.'.$waiter->id])->assertOk();
    $this->actingAs($waiter, 'sanctum')->postJson(api('/broadcasting/auth'), ['socket_id' => '1.2', 'channel_name' => 'private-user.'.$owner->id])->assertForbidden();
    $this->actingAs($waiter, 'sanctum')->postJson(api('/broadcasting/auth'), ['socket_id' => '1.2', 'channel_name' => "private-establishment.{$e->id}.floor"])->assertOk();
    $this->actingAs(memberOf($e, SystemRole::Kitchen), 'sanctum')
        ->postJson(api('/broadcasting/auth'), ['socket_id' => '1.2', 'channel_name' => "private-establishment.{$e->id}.floor"])->assertForbidden();
});
