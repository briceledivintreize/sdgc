<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Rapports et tableau de bord — cahier §9.5, §11.1, §26 ; docs/11-finance.md R144, R145 ;
| écart E10 (définitions écrites des indicateurs).
*/

/**
 * Journée type : commande 1 (12 500, TVA 19,25 % incluse) payée par carte avec pourboire ;
 * commande 2 (6 500) acceptée, non payée ; commande 3 refusée.
 */
function businessDay(): array
{
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $invoice = prepareInvoice($ctx);
    pay($ctx, $invoice['id'], ['amount' => '12500', 'tip' => '700', 'method' => 'card', 'reference' => 'TPE'])->assertCreated();

    foreach (['accept', 'reject'] as $action) {
        asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $id = DB::table('orders')->where('status', 'submitted')->value('id');
        test()->actingAs($ctx['owner'], 'sanctum')
            ->postJson(establishmentApi($e, "/orders/{$id}/{$action}"), $action === 'reject' ? ['reason' => 'Fermeture'] : [])
            ->assertOk();
    }

    return $ctx;
}

it('calcule les indicateurs de la période selon leurs définitions (R144)', function (): void {
    $ctx = businessDay();

    $report = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/reports/summary'))
        ->assertOk()->json('data');

    // Commandes : créées (3), refusée (1), facturables (2).
    expect($report['orders']['created'])->toMatchArray(['count' => 3])
        ->and($report['orders']['created']['amount']['amount'])->toBe(12500 + 6500 + 6500)
        ->and($report['orders']['rejected']['count'])->toBe(1)
        ->and($report['orders']['billable'])->toBe(2)
        ->and($report['orders']['delivered']['count'])->toBe(0);

    // CA brut = 19 000 TTC ; taxes = somme des taxes des lignes ; CA net = brut − taxes − remises.
    $tax = (int) DB::table('orders')->whereNotIn('status', ['rejected'])->sum('tax_total');
    expect($report['revenue']['gross']['amount'])->toBe(19000)
        ->and($report['revenue']['taxes']['amount'])->toBe($tax)
        ->and($report['revenue']['net']['amount'])->toBe(19000 - $tax)
        ->and($report['revenue']['average_basket']['amount'])->toBe(9500);

    // Encaissé : 12 500, pourboire à part ; restant dû : la commande non payée.
    expect($report['collections']['collected']['amount'])->toBe(12500)
        ->and($report['collections']['tips']['amount'])->toBe(700)
        ->and($report['collections']['by_method']['card']['count'])->toBe(1)
        ->and($report['outstanding']['amount'])->toBe(6500);

    $products = collect($report['products'])->keyBy('name.fr');
    expect($products['Poulet DG']['quantity'])->toBe(2)
        ->and($products['Poulet DG']['amount']['amount'])->toBe(13000)
        ->and($products['Mojito']['quantity'])->toBe(2)
        ->and($report['categories'][0]['name']['fr'])->toBe('Plats')
        ->and($report['categories'][0]['amount']['amount'])->toBe(19000);
});

it('exclut les commandes de test des rapports', function (): void {
    $ctx = readyToOrder([], 'test');
    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/reports/summary'))
        ->assertJsonPath('data.orders.created.count', 0)
        ->assertJsonPath('data.revenue.gross.amount', 0)
        ->assertJsonPath('data.revenue.average_basket.amount', 0);
});

it('présente le tableau de bord du jour avec des données réelles (R145)', function (): void {
    $ctx = businessDay();
    $e = $ctx['establishment'];
    $waiter = memberOf($e, SystemRole::Waiter);
    foreach ($ctx['tickets'] as $ticket) {
        $this->actingAs($ctx['owner'], 'sanctum')->postJson(establishmentApi($e, "/kds/tickets/{$ticket['id']}/ready"))->assertOk();
    }
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($e, "/orders/{$ctx['orderId']}/deliver"))->assertOk();

    $board = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/dashboard'))->assertOk()->json('data');

    expect($board['operations'])->toMatchArray(['incoming' => 0, 'preparing' => 1, 'ready' => 0, 'delivered_today' => 1, 'occupied_tables' => 1])
        ->and($board['sales']['amount'])->toBe(19000)
        ->and($board['collected']['amount'])->toBe(12500)
        ->and($board['outstanding']['amount'])->toBe(6500)
        ->and($board['top_products'][0]['name']['fr'])->toBe('Poulet DG')
        ->and(collect($board['stations'])->pluck('station')->all())->toBe(['Bar', 'Cuisine'])
        ->and($board['waiters'][0])->toMatchArray(['name' => $waiter->name, 'deliveries' => 1])
        ->and($board['stock_alerts'])->toBeNull()
        ->and($board['cash_open'])->toBeFalse();

    // Servie et payée : clôturée.
    expect(DB::table('orders')->where('id', $ctx['orderId'])->value('status'))->toBe('closed');
});

it('réserve les rapports et valide la période', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];

    $this->actingAs(memberOf($e, SystemRole::Cashier), 'sanctum')->getJson(establishmentApi($e, '/reports/summary'))->assertForbidden();
    $this->actingAs(memberOf($e, SystemRole::Auditor), 'sanctum')->getJson(establishmentApi($e, '/dashboard'))->assertOk();
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/reports/summary?from=2026-11-30&to=2026-11-01'))
        ->assertUnprocessable()->assertJsonPath('code', 'report_period_invalid');
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/reports/summary?from=2024-01-01&to=2026-01-01'))
        ->assertUnprocessable()->assertJsonPath('code', 'report_period_too_long');
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/reports/summary?from=pas-une-date'))
        ->assertUnprocessable()->assertJsonValidationErrors('from');
});
