<?php

declare(strict_types=1);

use App\Modules\CashRegister\Models\CashMovement;
use App\Modules\IdentityAccess\Roles\SystemRole;
use Illuminate\Support\Facades\DB;

/*
| Caisse — cahier §9.4 ; docs/11-finance.md R139 à R142 ; scénario 15 (« le gérant
| clôture la caisse : le système calcule l'attendu et enregistre l'écart éventuel »).
*/

it('calcule l’attendu à la clôture et enregistre l’écart (scénario 15)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $session = openCash($ctx, '10000');
    $invoice = prepareInvoice($ctx);

    pay($ctx, $invoice['id'], ['amount' => '12500', 'tip' => '1000', 'method' => 'cash'])->assertCreated();
    $paymentId = DB::table('payments')->value('id');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/cash/movements'), ['type' => 'expense', 'amount' => '2000', 'reason' => 'Achat de glace'])->assertCreated();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/cash/movements'), ['type' => 'deposit', 'amount' => '500', 'reason' => 'Monnaie'])->assertCreated();
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/payments/{$paymentId}/refunds"), ['amount' => '1500', 'reason' => 'Plat oublié'])->assertCreated();

    // Attendu : 10 000 + (12 500 + 1 000) + 500 − 2 000 − 1 500 = 20 500.
    $report = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/cash/current'))->assertOk()->json('data');
    expect($report['current_expected']['amount'])->toBe(20500)
        ->and($report['payments_by_method']['cash'])->toMatchArray(['count' => 1])
        ->and($report['payments_by_method']['cash']['amount']['amount'])->toBe(12500)
        ->and($report['tips']['amount'])->toBe(1000)
        ->and($report['refunds']['amount'])->toBe(1500)
        ->and($report['movements'])->toHaveCount(4);

    // Un écart exige une explication.
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/cash/sessions/{$session['id']}/close"), ['counted_amount' => '20000'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'cash_discrepancy_note_required')
        ->assertJsonPath('context.discrepancy', -500);

    $closed = $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($e, "/cash/sessions/{$session['id']}/close"), ['counted_amount' => '20000', 'note' => 'Billet de 500 manquant'])
        ->assertOk()
        ->json('data');
    expect($closed)->toMatchArray(['status' => 'closed', 'closing_note' => 'Billet de 500 manquant'])
        ->and($closed['expected_amount']['amount'])->toBe(20500)
        ->and($closed['closing_amount']['amount'])->toBe(20000)
        ->and($closed['discrepancy']['amount'])->toBe(-500);

    // Session clôturée : figée ; les espèces demandent une nouvelle ouverture.
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/cash/sessions/{$session['id']}/close"), ['counted_amount' => '20000', 'note' => 'x'])
        ->assertStatus(409)->assertJsonPath('code', 'cash_session_closed');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/cash/movements'), ['type' => 'expense', 'amount' => '100', 'reason' => 'Test'])
        ->assertStatus(409)->assertJsonPath('code', 'cash_session_required');
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/cash/current'))->assertJsonPath('data', null);
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/cash/sessions'))->assertJsonPath('data.0.discrepancy.amount', -500);

    expect(DB::table('audit_logs')->where('action', 'cash.closed')->count())->toBe(1);
});

it('clôture sans commentaire quand il n’y a pas d’écart', function (): void {
    $ctx = billableTable();
    $session = openCash($ctx, '5000');

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($ctx['establishment'], "/cash/sessions/{$session['id']}/close"), ['counted_amount' => '5000'])
        ->assertOk()->assertJsonPath('data.discrepancy.amount', 0);
});

it('n’ouvre qu’une seule caisse à la fois (R139)', function (): void {
    $ctx = billableTable();
    openCash($ctx);

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($ctx['establishment'], '/cash/sessions'), ['opening_amount' => '0'])
        ->assertStatus(409)->assertJsonPath('code', 'cash_session_already_open');
    expect(DB::table('cash_sessions')->count())->toBe(1);
});

it('valide les mouvements manuels et ne les modifie jamais (R140)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    openCash($ctx);

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/cash/movements'), ['type' => 'payment_in', 'amount' => '100', 'reason' => 'xxx'])
        ->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/cash/movements'), ['type' => 'expense', 'amount' => '100'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/cash/movements'), ['type' => 'expense', 'amount' => '-100', 'reason' => 'xxx'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');

    $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, '/cash/movements'), ['type' => 'withdrawal', 'amount' => '100', 'reason' => 'Dépôt banque'])->assertCreated();
    $movement = CashMovement::query()->first();
    expect(fn () => $movement?->update(['amount' => 1]))->toThrow(LogicException::class);
});

it('réserve la caisse aux caissiers et au gérant', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];

    $this->actingAs(memberOf($e, SystemRole::Waiter), 'sanctum')->postJson(establishmentApi($e, '/cash/sessions'), ['opening_amount' => '0'])->assertForbidden();
    $this->actingAs(memberOf($e, SystemRole::Kitchen), 'sanctum')->getJson(establishmentApi($e, '/cash/current'))->assertForbidden();
    $this->actingAs(memberOf($e, SystemRole::Cashier), 'sanctum')->postJson(establishmentApi($e, '/cash/sessions'), ['opening_amount' => '0'])->assertCreated();
});
