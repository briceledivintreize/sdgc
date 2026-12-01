<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Effacement sur demande des données d'un client — décision D7 ;
| docs/15-donnees-personnelles.md R197 à R199.
*/

/** La commande nommée (Awa Mensah, +228…) de la journée type. */
function namedOrderId(): string
{
    return (string) DB::table('orders')->whereNotNull('customer_phone')->value('id');
}

it('efface tout de suite les données d’une commande, sans toucher aux montants (R197, R198)', function (): void {
    $ctx = dayWithPersonalData();
    $financial = financialFingerprint();
    // L'autre commande de la journée (celle du chat et du paiement nommé) n'est pas concernée.
    $target = namedOrderId();

    $result = $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$target}/erase-customer-data"), ['reason' => 'Demande du client au comptoir'])
        ->assertOk()->json('data');

    expect($result)->toMatchArray(['orders_in_scope' => 1, 'orders' => 2])
        ->and(DB::table('orders')->where('id', $target)->first(['customer_name', 'customer_phone', 'customer_note']))
        ->toEqual((object) ['customer_name' => null, 'customer_phone' => null, 'customer_note' => null])
        ->and(DB::table('order_items')->where('order_id', $target)->whereNotNull('note')->count())->toBe(0)
        ->and(personalDataLeft())->toMatchArray(['orders' => 1, 'messages' => 1, 'payments' => 1])
        ->and(financialFingerprint())->toEqual($financial);

    // R199 : journalisé avec le motif et les volumes, jamais avec ce qui a été effacé.
    $audit = (string) DB::table('audit_logs')->where('action', 'privacy.customer_data_erased')->value('after_snapshot');
    expect($audit)->toContain('Demande du client au comptoir')
        ->not->toContain('Awa')->not->toContain('228')->not->toContain('Mensah');
});

it('étend l’effacement au chat, aux demandes et au payeur des commandes du même client (R197)', function (): void {
    $ctx = dayWithPersonalData();
    // La commande suivie (chat, paiement nommé) reçoit le même téléphone : c'est le même client.
    DB::table('orders')->where('id', $ctx['orderId'])->update(['customer_phone' => '+22890123456']);
    $other = readyToOrder();
    asCustomer($other['cookie'])->postJson(api('/public/orders'), [
        'items' => [orderLine($other['product'])], 'customer_phone' => '+228 90 12 34 56', 'customer_name' => 'Awa',
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    $result = $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], '/orders/'.namedOrderId().'/erase-customer-data'), [
            'reason' => 'Demande écrite du client', 'same_phone' => true,
        ])->assertOk()->json('data');

    expect($result)->toMatchArray(['orders_in_scope' => 2, 'chat_messages' => 1, 'payments' => 1, 'service_requests' => 1])
        ->and(DB::table('orders')->where('establishment_id', $ctx['establishment']->id)->whereNotNull('customer_phone')->count())->toBe(0)
        // Un autre établissement n'est jamais touché, même pour le même téléphone.
        ->and(DB::table('orders')->where('establishment_id', $other['establishment']->id)->value('customer_name'))->toBe('Awa');
});

it('réserve l’effacement aux responsables, avec un motif (R197)', function (): void {
    $ctx = dayWithPersonalData();
    $e = $ctx['establishment'];
    $path = establishmentApi($e, '/orders/'.namedOrderId().'/erase-customer-data');

    foreach ([SystemRole::Waiter, SystemRole::Cashier, SystemRole::FloorManager] as $role) {
        $this->actingAs(memberOf($e, $role), 'sanctum')->postJson($path, ['reason' => 'Demande du client'])->assertForbidden();
    }
    $this->actingAs(memberOf($e, SystemRole::Manager), 'sanctum')->postJson($path, [])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/orders/'.Str::uuid().'/erase-customer-data'), ['reason' => 'Demande du client'])
        ->assertNotFound();

    expect(personalDataLeft()['orders'])->toBe(2);
    $this->actingAs(memberOf($e, SystemRole::Manager), 'sanctum')->postJson($path, ['reason' => 'Demande du client'])->assertOk();
});
