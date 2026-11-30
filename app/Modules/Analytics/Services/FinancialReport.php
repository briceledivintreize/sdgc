<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Services;

use App\Modules\Billing\Contracts\CollectionStats;
use App\Modules\CashRegister\Contracts\CashReports;
use App\Modules\Catalog\Contracts\CatalogStats;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Inventory\Contracts\StockAlerts;
use App\Modules\Ordering\Contracts\SalesStats;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Rapports et tableau de bord (cahier §9.5, §11.1 ; docs/11-finance.md R144, R145).
 * Chaque chiffre suit la formule écrite de R144 ; aucune valeur n'est inventée.
 */
final readonly class FinancialReport
{
    public function __construct(
        private SalesStats $sales,
        private CollectionStats $collections,
        private CashReports $cash,
        private CatalogStats $catalog,
        private TableSessions $tables,
        private UserDirectory $users,
        private EstablishmentDirectory $establishments,
        private TenantContext $tenant,
        private StockAlerts $stock,
    ) {}

    /** @return array<string, mixed> */
    public function period(string $fromDate, string $toDate): array
    {
        [$currency, $from, $to] = $this->bounds($fromDate, $toDate);
        $money = fn (int $amount): array => Money::of($amount, $currency)->toApi();
        $counted = fn (array $row): array => ['count' => $row['count'], 'amount' => $money($row['amount'])];

        $summary = $this->sales->summary($fromDate, $toDate);
        $billable = $summary['billable'];
        $collected = $this->collections->forPeriod($from, $to);
        $products = $this->sales->byProduct($fromDate, $toDate);

        return [
            'period' => ['from' => $fromDate, 'to' => $toDate, 'starts_at' => $from->toIso8601String(), 'ends_at' => $to->toIso8601String()],
            'orders' => [
                'created' => $counted($summary['created']),
                'rejected' => $counted($summary['rejected']),
                'cancelled' => $counted($summary['cancelled']),
                'delivered' => $counted($summary['delivered']),
                'closed' => $counted($summary['closed']),
                'billable' => $billable['count'],
            ],
            'revenue' => [
                'gross' => $money($billable['amount']),
                'taxes' => $money($billable['tax']),
                'discounts' => $money($billable['discount']),
                'net' => $money($billable['amount'] - $billable['tax'] - $billable['discount']),
                'average_basket' => $money($billable['count'] === 0 ? 0 : intdiv($billable['amount'], $billable['count'])),
            ],
            'collections' => [
                'collected' => $money($collected['collected']),
                'tips' => $money($collected['tips']),
                'by_method' => array_map($counted, $collected['by_method']),
                'refunds' => $counted($collected['refunds']),
                'voided' => $counted($collected['voided']),
            ],
            'outstanding' => $money($this->outstanding()),
            'products' => array_map(fn (array $p): array => [...$p, 'amount' => $money($p['amount'])], $products),
            'categories' => array_map(fn (array $c): array => [...$c, 'amount' => $money($c['amount'])], $this->byCategory($products)),
            'cash_discrepancies' => array_map(fn (array $s): array => [
                ...$s,
                'expected' => $money($s['expected']),
                'counted' => $money($s['counted']),
                'discrepancy' => $money($s['discrepancy']),
            ], $this->cash->closedBetween($from, $to)),
        ];
    }

    /** @return array<string, mixed> */
    public function dashboard(string $businessDate): array
    {
        [$currency, $from, $to] = $this->bounds($businessDate, $businessDate);
        $money = fn (int $amount): array => Money::of($amount, $currency)->toApi();
        $summary = $this->sales->summary($businessDate, $businessDate);
        $products = $this->sales->byProduct($businessDate, $businessDate);
        $waiters = $this->sales->waiterActivity($businessDate);
        $names = $this->users->names(array_keys($waiters));
        $waiterRows = [];

        foreach ($waiters as $userId => $count) {
            $waiterRows[] = ['name' => $names[$userId] ?? '', 'deliveries' => $count];
        }

        usort($waiterRows, fn (array $a, array $b): int => $b['deliveries'] <=> $a['deliveries']);

        return [
            'business_date' => $businessDate,
            'operations' => [...$this->sales->operations($businessDate), 'occupied_tables' => $this->tables->occupiedTableCount()],
            'sales' => $money($summary['billable']['amount']),
            'collected' => $money($this->collections->forPeriod($from, $to)['collected']),
            'outstanding' => $money($this->outstanding()),
            'top_products' => array_map(fn (array $p): array => [...$p, 'amount' => $money($p['amount'])], array_slice($products, 0, 5)),
            'top_categories' => array_map(fn (array $c): array => [...$c, 'amount' => $money($c['amount'])], array_slice($this->byCategory($products), 0, 5)),
            'stations' => $this->sales->stationActivity($businessDate),
            'waiters' => $waiterRows,
            'cash_open' => $this->cash->isOpen(),
            // §11.1, R167 : articles au seuil ou en dessous.
            'stock_alerts' => $this->stock->low(),
        ];
    }

    /**
     * R169 : indicateurs de performance. Les taux sont en pour mille, entiers, pour
     * éviter toute arithmétique flottante côté serveur.
     *
     * @return array<string, mixed>
     */
    public function performance(string $fromDate, string $toDate): array
    {
        [$currency] = $this->bounds($fromDate, $toDate);
        $tz = $this->establishments->find($this->tenant->requireEstablishmentId())->timezone ?? 'UTC';
        $p = $this->sales->performance($fromDate, $toDate, $tz);
        $perMille = fn (int $part, int $whole): ?int => $whole === 0 ? null : intdiv($part * 1000, $whole);

        return [
            'orders' => $p['orders'],
            'average_acceptance_seconds' => $p['average_acceptance_seconds'],
            'average_preparation_seconds' => $p['average_preparation_seconds'],
            'average_service_seconds' => $p['average_service_seconds'],
            'cancellation_rate_per_mille' => $perMille($p['rejected_or_cancelled'], $p['orders']),
            'complaint_rate_per_mille' => $perMille($p['with_issue'], $p['billable']),
            'late' => ['count' => $p['late'], 'rate_per_mille' => $perMille($p['late'], $p['orders'])],
            // Commandes par session, au centième (entier ÷ 100).
            'orders_per_session_hundredths' => $p['table_sessions'] === 0 ? null : intdiv($p['orders'] * 100, $p['table_sessions']),
            // R169 : empêchée par construction (R75) ; aucun chiffre inventé.
            'duplicates' => null,
            'by_day' => array_map(fn (array $d): array => [...$d, 'gross' => Money::of($d['gross'], $currency)->toApi()], $p['by_day']),
            'by_hour' => $p['by_hour'],
        ];
    }

    /** Journée d'exploitation courante (R76). */
    public function today(): string
    {
        $id = $this->tenant->requireEstablishmentId();
        $establishment = $this->establishments->find($id);
        $cutoff = $this->establishments->settings($id)->businessDayCutoff;
        $now = CarbonImmutable::now($establishment->timezone ?? 'UTC');
        [$h, $m] = array_map('intval', explode(':', $cutoff));

        return ($now->hour * 60 + $now->minute < $h * 60 + $m ? $now->subDay() : $now)->toDateString();
    }

    /** R144 : soldes des additions ouvertes + commandes facturables non encore facturées. */
    private function outstanding(): int
    {
        $open = $this->sales->openBillableTotals();
        $invoiced = $this->collections->invoicedOrderIds(array_map('strval', array_keys($open)));
        $unbilled = array_sum(array_diff_key($open, array_flip($invoiced)));

        return $this->collections->openBalance() + $unbilled;
    }

    /**
     * @param  list<array{product_id: string|null, name: array<string, string>, quantity: int, amount: int}>  $products
     * @return list<array{category_id: string|null, name: array<string, string>|null, quantity: int, amount: int}>
     */
    private function byCategory(array $products): array
    {
        $categories = $this->catalog->categoriesOf(array_values(array_filter(array_column($products, 'product_id'), 'is_string')));
        $grouped = [];

        foreach ($products as $p) {
            $category = $p['product_id'] === null ? null : ($categories[$p['product_id']] ?? null);
            $key = $category['id'] ?? 'deleted';
            $grouped[$key] ??= ['category_id' => $category['id'] ?? null, 'name' => $category['name'] ?? null, 'quantity' => 0, 'amount' => 0];
            $grouped[$key]['quantity'] += $p['quantity'];
            $grouped[$key]['amount'] += $p['amount'];
        }

        $result = array_values($grouped);
        usort($result, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        return $result;
    }

    /**
     * Bornes d'une période de journées d'exploitation : du début de la première à la fin de
     * la dernière (heure de bascule, fuseau de l'établissement), converties en UTC.
     *
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    private function bounds(string $fromDate, string $toDate): array
    {
        $id = $this->tenant->requireEstablishmentId();
        $establishment = $this->establishments->find($id);
        $tz = $establishment->timezone ?? 'UTC';
        $cutoff = $this->establishments->settings($id)->businessDayCutoff;

        $from = CarbonImmutable::parse("{$fromDate} {$cutoff}", $tz)->utc();
        $to = CarbonImmutable::parse("{$toDate} {$cutoff}", $tz)->addDay()->utc();

        return [$establishment->currency ?? 'XAF', $from, $to];
    }
}
