<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use Illuminate\Support\Facades\DB;

/*
| Rapports avancés et exports — cahier §17, §26 ; docs/13-chat-stocks-analytics.md
| R169 à R171. La journée type (businessDay) est définie dans tests/Pest.php.
*/

it('mesure la performance de la période selon ses définitions (R169)', function (): void {
    $ctx = businessDay();
    $e = $ctx['establishment'];
    $accepted = DB::table('orders')->whereNotNull('accepted_at')->get(['submitted_at', 'accepted_at']);

    $report = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/reports/performance'))
        ->assertOk()->json('data');

    // 3 commandes, dont 1 refusée : 333 ‰ ; aucune réclamation ni retard ; une seule session de table.
    expect($report['orders'])->toBe(3)
        ->and($report['cancellation_rate_per_mille'])->toBe(333)
        ->and($report['complaint_rate_per_mille'])->toBe(0)
        ->and($report['late'])->toBe(['count' => 0, 'rate_per_mille' => 0])
        ->and($report['orders_per_session_hundredths'])->toBe(300)
        ->and($report['duplicates'])->toBeNull()
        ->and($report['average_preparation_seconds'])->toBeNull()
        ->and(array_sum(array_column($report['by_hour'], 'orders')))->toBe(3)
        ->and($report['by_day'][0]['orders'])->toBe(3)
        ->and($report['by_day'][0]['gross']['amount'])->toBe(19000);

    $expected = (int) round($accepted->avg(fn (object $o): float => strtotime($o->accepted_at) - strtotime($o->submitted_at)));
    expect(abs($report['average_acceptance_seconds'] - $expected))->toBeLessThanOrEqual(1);

    // Les commandes de test sont exclues.
    DB::table('orders')->update(['is_test' => true]);
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/reports/performance'))
        ->assertJsonPath('data.orders', 0)->assertJsonPath('data.cancellation_rate_per_mille', null);
});

it('exporte les ventes en CSV pour tableur, sans donnée client (R170, R171)', function (): void {
    $ctx = businessDay();
    $e = $ctx['establishment'];

    $response = $this->actingAs($ctx['owner'], 'sanctum')->get(establishmentApi($e, '/exports/sales'))->assertOk();
    $csv = (string) $response->getContent();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment; filename="sales-')
        ->and(str_starts_with((string) $csv, "\u{FEFF}"))->toBeTrue();

    $rows = array_map(fn (string $line): array => str_getcsv($line, ';'), array_filter(explode("\r\n", substr((string) $csv, 3))));
    expect($rows[0][0])->toBe('Journée')
        ->and(count($rows))->toBe(1 + 3) // commande 1 (plat, cocktails) + commande 2 ; la refusée n'est pas une vente
        ->and(collect($rows)->pluck(6)->all())->toContain('Poulet DG', 'Mojito')
        ->and((string) $csv)->not->toContain('Anniversaire')->not->toContain('Sans piment');

    expect(DB::table('audit_logs')->where('action', 'report.exported')->value('after_snapshot'))->toContain('sales');
});

it('exporte paiements et caisse, en neutralisant les formules (R170)', function (): void {
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $session = openCash($ctx);
    $invoice = prepareInvoice($ctx);
    pay($ctx, $invoice['id'], ['amount' => '12500', 'method' => 'mobile_money', 'reference' => '=HYPERLINK("x")'])->assertCreated();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($e, "/cash/sessions/{$session['id']}/close"), ['counted_amount' => '10000'])->assertOk();

    $payments = (string) $this->actingAs($ctx['owner'], 'sanctum')->get(establishmentApi($e, '/exports/payments'))->assertOk()->getContent();
    expect($payments)->toContain('"mobile_money"')
        ->toContain('"\'=HYPERLINK(""x"")"')
        ->toContain('"12500"')
        ->toContain($ctx['owner']->name);

    $cash = (string) $this->actingAs($ctx['owner'], 'sanctum')->get(establishmentApi($e, '/exports/cash'))->assertOk()->getContent();
    expect($cash)->toContain('Clôturée le')->toContain('"10000"');
});

it('réserve les exports à reports.export et borne la période', function (): void {
    [$owner, $e] = ownerWithEstablishment();
    $auditor = memberOf($e, SystemRole::Auditor);
    $manager = memberOf($e, SystemRole::Manager);

    $this->actingAs($auditor, 'sanctum')->getJson(establishmentApi($e, '/reports/performance'))->assertOk();
    $this->actingAs($auditor, 'sanctum')->getJson(establishmentApi($e, '/exports/sales'))->assertForbidden();
    $this->actingAs($manager, 'sanctum')->get(establishmentApi($e, '/exports/sales'))->assertOk();
    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($e, '/exports/customers'))->assertNotFound();
    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($e, '/exports/sales?from=2026-01-01&to=2027-06-01'))
        ->assertUnprocessable()->assertJsonPath('code', 'report_period_too_long');

    expect(DB::table('audit_logs')->where('action', 'report.exported')->count())->toBe(1);
});
