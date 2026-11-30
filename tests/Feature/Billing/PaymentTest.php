<?php

declare(strict_types=1);

use App\Modules\Billing\Models\Payment;
use App\Modules\IdentityAccess\Roles\SystemRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Paiements — cahier §9.2 à §9.4, §17 ; docs/11-finance.md R134 à R138 ; scénario 14
| (« un paiement est envoyé deux fois : une seule opération financière est comptabilisée »).
*/

it('ne compte qu’une fois un paiement envoyé deux fois (scénario 14)', function (): void {
    $ctx = billableTable();
    $invoice = prepareInvoice($ctx);
    $key = (string) Str::uuid();
    $body = ['amount' => '5000', 'method' => 'card', 'reference' => 'TPE-42'];

    pay($ctx, $invoice['id'], $body, $key)->assertCreated()->assertJsonPath('meta.replayed', false);
    pay($ctx, $invoice['id'], $body, $key)->assertOk()->assertJsonPath('meta.replayed', true)
        ->assertJsonPath('data.balance.amount', 7500);

    expect(DB::table('payments')->count())->toBe(1);

    // Même clé, autre contenu : refusé.
    pay($ctx, $invoice['id'], [...$body, 'amount' => '6000'], $key)->assertStatus(409)->assertJsonPath('code', 'idempotency_conflict');

    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/invoices/{$invoice['id']}/payments"), $body)
        ->assertStatus(400)->assertJsonPath('code', 'idempotency_key_required');
});

it('accepte des paiements partiels par payeur jusqu’au solde, puis règle et clôture (R131, R132)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $invoice = prepareInvoice($ctx);

    pay($ctx, $invoice['id'], ['amount' => '6000', 'method' => 'card', 'reference' => 'A1', 'payer_label' => 'Awa'])
        ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.balance.amount', 6500);
    pay($ctx, $invoice['id'], ['amount' => '6500', 'method' => 'mobile_money', 'reference' => 'MM-778', 'payer_label' => 'Paul'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.balance.amount', 0)
        ->assertJsonPath('data.payments.1.payer_label', 'Paul');

    // §9.1 : payée n'est pas servie ; elle se clôture une fois servie.
    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('status'))->toBe('accepted');
    foreach ($ctx['tickets'] as $ticket) {
        $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$ticket['id']}/ready"))->assertOk();
    }
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))
        ->assertOk()->assertJsonPath('data.status', 'closed');

    pay($ctx, $invoice['id'], ['amount' => '100', 'method' => 'card', 'reference' => 'A2'])
        ->assertStatus(409)->assertJsonPath('code', 'invoice_not_open');
});

it('clôture les commandes déjà servies au règlement de l’addition (R132)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    foreach ($ctx['tickets'] as $ticket) {
        $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$ticket['id']}/ready"))->assertOk();
    }
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))->assertOk();
    $invoice = prepareInvoice($ctx);

    pay($ctx, $invoice['id'], ['amount' => '12500', 'method' => 'card', 'reference' => 'TPE'])->assertCreated();

    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('status'))->toBe('closed');
});

it('refuse le trop-perçu ; le pourboire reste à part (R136)', function (): void {
    $ctx = billableTable();
    $invoice = prepareInvoice($ctx);

    pay($ctx, $invoice['id'], ['amount' => '13000', 'method' => 'card', 'reference' => 'X'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'payment_exceeds_balance')
        ->assertJsonPath('context.balance.amount', 12500);

    pay($ctx, $invoice['id'], ['amount' => '12500', 'tip' => '500', 'method' => 'card', 'reference' => 'X'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.payments.0.tip.amount', 500)
        ->assertJsonPath('data.paid.amount', 12500);

    pay($ctx, $invoice['id'], ['amount' => '0', 'method' => 'card', 'reference' => 'X'])->assertUnprocessable()->assertJsonValidationErrors('amount');
    pay($ctx, $invoice['id'], ['amount' => '10.5', 'method' => 'card', 'reference' => 'X'])->assertUnprocessable()->assertJsonValidationErrors('amount');
});

it('exige une caisse ouverte pour les espèces, et une référence pour la carte et le Mobile Money (R134, R137)', function (): void {
    $ctx = billableTable();
    $invoice = prepareInvoice($ctx);

    pay($ctx, $invoice['id'], ['amount' => '5000', 'method' => 'cash'])->assertStatus(409)->assertJsonPath('code', 'cash_session_required');
    pay($ctx, $invoice['id'], ['amount' => '5000', 'method' => 'card'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    pay($ctx, $invoice['id'], ['amount' => '5000', 'method' => 'cheque'])->assertUnprocessable()->assertJsonValidationErrors('method');

    $session = openCash($ctx);
    pay($ctx, $invoice['id'], ['amount' => '5000', 'tip' => '200', 'method' => 'cash'])->assertCreated();

    $movement = DB::table('cash_movements')->where('cash_session_id', $session['id'])->first();
    expect($movement->type)->toBe('payment_in')->and((int) $movement->amount)->toBe(5200)->and($movement->direction)->toBe('in');
});

it('annule un paiement erroné avec motif, sans jamais le supprimer (R138)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    openCash($ctx);
    $invoice = prepareInvoice($ctx);
    $paymentId = pay($ctx, $invoice['id'], ['amount' => '5000', 'method' => 'cash'])->json('meta.payment_id');
    $cashier = memberOf($e, SystemRole::Cashier);

    $this->actingAs($cashier, 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/void"), ['reason' => 'Erreur'])->assertForbidden();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/void"), [])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/void"), ['reason' => 'Mauvaise table'])
        ->assertOk()
        ->assertJsonPath('data.balance.amount', 12500)
        ->assertJsonPath('data.payments.0.status', 'voided')
        ->assertJsonPath('data.payments.0.void_reason', 'Mauvaise table')
        ->assertJsonPath('data.payments.0.voided_by', $ctx['owner']->name);

    expect(DB::table('payments')->count())->toBe(1)
        ->and(DB::table('cash_movements')->where('type', 'payment_void')->value('amount'))->toBe(5000)
        ->and(DB::table('audit_logs')->where('action', 'payment.voided')->count())->toBe(1);

    expect(fn () => Payment::query()->withoutGlobalScopes()->first()?->delete())->toThrow(LogicException::class);
});

it('rembourse sur une addition réglée, dans la limite du paiement (R138)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $invoice = prepareInvoice($ctx);
    $paymentId = pay($ctx, $invoice['id'], ['amount' => '6000', 'method' => 'card', 'reference' => 'A'])->json('meta.payment_id');

    // Addition encore due : rien à rembourser.
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/refunds"), ['amount' => '1000', 'reason' => 'Geste'])
        ->assertStatus(409)->assertJsonPath('code', 'refund_not_allowed');

    pay($ctx, $invoice['id'], ['amount' => '6500', 'method' => 'card', 'reference' => 'B'])->assertCreated();

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/refunds"), ['amount' => '7000', 'reason' => 'Geste'])
        ->assertUnprocessable()->assertJsonPath('code', 'refund_exceeds_payment');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/refunds"), ['amount' => '1000', 'reason' => 'Plat froid, geste commercial'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.refunded.amount', 1000)
        ->assertJsonPath('data.refunds.0.reason', 'Plat froid, geste commercial');

    // Une addition réglée ne s'annule plus : on rembourse.
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/void"), ['reason' => 'Erreur'])
        ->assertStatus(409)->assertJsonPath('code', 'invoice_closed');
});

it('rembourse le trop-perçu après l’annulation d’une commande payée, puis règle l’addition', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $invoice = prepareInvoice($ctx);
    $paymentId = pay($ctx, $invoice['id'], ['amount' => '5000', 'method' => 'card', 'reference' => 'A'])->json('meta.payment_id');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/cancel"), ['reason' => 'Rupture'])->assertOk();

    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, "/invoices/{$invoice['id']}"))
        ->assertJsonPath('data.balance.amount', -5000)
        ->assertJsonPath('data.to_refund', true);

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/refunds"), ['amount' => '5000', 'reason' => 'Commande annulée'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.due.amount', 0);
});
