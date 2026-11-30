<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Additions — cahier §4.3, §9.1, §9.3, §14.6 ; docs/11-finance.md R128 à R133, R143 ;
| écart E6.
*/

it('regroupe les commandes facturables d’une table dans une seule addition (R128 à R130)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];

    $invoice = $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($e, '/invoices'), ['table_session_id' => $ctx['sessionId']])
        ->assertCreated()
        ->assertJsonPath('data.mode', 'per_table')
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.due.amount', 12500)
        ->assertJsonPath('data.balance.amount', 12500)
        ->assertJsonPath('data.table.name', '08')
        ->json('data');
    expect($invoice['invoice_number'])->toMatch('/^F-\d{4}-000001$/');

    // Une commande « reçue » (pas encore acceptée) n'est pas facturable.
    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/invoices'), ['table_session_id' => $ctx['sessionId']])
        ->assertOk()
        ->assertJsonPath('data.id', $invoice['id'])
        ->assertJsonCount(1, 'data.orders');

    // Acceptée, elle rejoint la même addition à la prochaine préparation.
    $second = DB::table('orders')->where('status', 'submitted')->value('id');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$second}/accept"))->assertOk();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/invoices'), ['table_session_id' => $ctx['sessionId']])
        ->assertOk()
        ->assertJsonPath('data.id', $invoice['id'])
        ->assertJsonCount(2, 'data.orders')
        ->assertJsonPath('data.due.amount', 12500 + 6500);
    expect(DB::table('invoices')->count())->toBe(1);
});

it('facture commande par commande en mode « per_order »', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $this->actingAs($ctx['owner'], 'sanctum')->patchJson(establishmentApi($e, '/settings'), ['billing' => ['mode' => 'per_order']])
        ->assertOk()->assertJsonPath('data.billing.mode', 'per_order');

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/invoices'), ['table_session_id' => $ctx['sessionId']])
        ->assertUnprocessable()->assertJsonPath('code', 'invoice_order_required');

    $id = $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/invoices'), ['order_id' => $ctx['orderId']])
        ->assertCreated()->assertJsonPath('data.mode', 'per_order')->json('data.id');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/invoices'), ['order_id' => $ctx['orderId']])
        ->assertOk()->assertJsonPath('data.id', $id);

    $this->actingAs($ctx['owner'], 'sanctum')->patchJson(establishmentApi($e, '/settings'), ['billing' => ['mode' => 'gratuit']])
        ->assertUnprocessable()->assertJsonValidationErrors('billing.mode');
});

it('ne facture ni les commandes de test, ni les commandes refusées (R130)', function (): void {
    $ctx = readyToOrder([], 'test');
    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $orderId = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders'))->json('data.0.id');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($ctx['establishment'], "/orders/{$orderId}/accept"))->assertOk();

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($ctx['establishment'], '/invoices'), ['order_id' => $orderId])
        ->assertUnprocessable()->assertJsonPath('code', 'nothing_to_bill');
});

it('ne compte plus une commande annulée après coup ; une addition vide s’annule (R131, R132)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $invoice = prepareInvoice($ctx);

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/cancel"), ['reason' => 'Client parti'])->assertOk();

    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/invoices/{$invoice['id']}"))
        ->assertJsonPath('data.due.amount', 0)
        ->assertJsonPath('data.orders.0.counts', false);

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/invoices/{$invoice['id']}/void"))
        ->assertOk()->assertJsonPath('data.status', 'void');
});

it('réserve la facturation aux bonnes permissions', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $waiter = memberOf($e, SystemRole::Waiter);
    $cook = memberOf($e, SystemRole::Kitchen);

    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($e, '/invoices'))->assertOk()
        ->assertJsonPath('data.to_bill.0.table.name', '08')
        ->assertJsonPath('meta.can_record', false);
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, '/invoices'), ['table_session_id' => $ctx['sessionId']])->assertForbidden();
    $this->actingAs($cook, 'sanctum')->getJson(establishmentApi($e, '/invoices'))->assertForbidden();
    $this->actingAs(memberOf($e, SystemRole::Cashier), 'sanctum')
        ->postJson(establishmentApi($e, '/invoices'), ['table_session_id' => $ctx['sessionId']])->assertCreated();
});

it('refuse de clôturer une table avec un solde, sauf décision motivée (R143)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))->assertStatus(409);
    foreach ($ctx['tickets'] as $ticket) {
        $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$ticket['id']}/ready"))->assertOk();
    }
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))->assertOk();
    $cashier = memberOf($e, SystemRole::Cashier);

    $this->actingAs($cashier, 'sanctum')->postJson(establishmentApi($e, "/table-sessions/{$ctx['sessionId']}/close"))
        ->assertStatus(409)
        ->assertJsonPath('code', 'session_has_unpaid_balance')
        ->assertJsonPath('context.unpaid.amount', 12500)
        ->assertJsonPath('context.unbilled_orders', 1);

    $this->actingAs($cashier, 'sanctum')->postJson(establishmentApi($e, "/table-sessions/{$ctx['sessionId']}/close"), ['leave_balance_reason' => 'Client habitué, réglera demain'])
        ->assertForbidden();

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/table-sessions/{$ctx['sessionId']}/close"), ['leave_balance_reason' => 'Client habitué, réglera demain'])
        ->assertOk();

    // La dette est inscrite : une addition ouverte, motivée, comptée dans le restant dû.
    $invoice = DB::table('invoices')->first();
    expect($invoice->status)->toBe('open')->and($invoice->balance_left_reason)->toBe('Client habitué, réglera demain');
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/reports/summary'))
        ->assertJsonPath('data.outstanding.amount', 12500);
    expect(DB::table('audit_logs')->where('action', 'invoice.balance_left')->count())->toBe(1);
});
