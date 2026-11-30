<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Services;

use App\Modules\Billing\Contracts\CollectionStats;
use App\Modules\CashRegister\Contracts\CashReports;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Ordering\Contracts\SalesStats;
use App\Support\Collections\Ids;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Exports CSV protégés (cahier §17 ; R170, R171) : UTF-8 avec BOM et séparateur « ; »
 * pour un tableur français, sans donnée personnelle des clients, protégés contre
 * l'injection de formules.
 */
final readonly class CsvExport
{
    public const TYPES = ['sales', 'payments', 'cash'];

    public function __construct(
        private SalesStats $sales,
        private CollectionStats $collections,
        private CashReports $cash,
        private TableDirectory $tables,
        private UserDirectory $users,
        private EstablishmentDirectory $establishments,
        private TenantContext $tenant,
    ) {}

    public function build(string $type, string $fromDate, string $toDate): string
    {
        [$tz, $from, $to] = $this->bounds($fromDate, $toDate);
        $local = fn (string $iso): string => CarbonImmutable::parse($iso)->setTimezone($tz)->format('Y-m-d H:i');
        $money = fn (int $amount, string $currency): string => Money::of($amount, $currency)->toDecimalString();

        [$header, $rows] = match ($type) {
            'sales' => $this->sales($fromDate, $toDate, $local, $money),
            'payments' => $this->payments($from, $to, $local, $money),
            default => $this->cashSessions($from, $to, $local),
        };

        $lines = [self::line($header)];

        foreach ($rows as $row) {
            $lines[] = self::line($row);
        }

        return "\u{FEFF}".implode("\r\n", $lines)."\r\n";
    }

    /** @return array{0: list<string>, 1: list<list<string|int>>} */
    private function sales(string $fromDate, string $toDate, \Closure $local, \Closure $money): array
    {
        $lines = $this->sales->exportLines($fromDate, $toDate);
        $tables = $this->tables->findMany(Ids::of(array_column($lines, 'table_id')));

        return [
            ['Journée', 'Commande', 'Reçue le', 'Table', 'Zone', 'Statut', 'Produit', 'Options', 'Quantité', 'Prix unitaire', 'Total ligne', 'Taux de taxe (%)', 'Taxe', 'Devise'],
            array_map(fn (array $l): array => [
                $l['business_date'], $l['number'], $local($l['submitted_at']),
                $tables[$l['table_id']]->displayName ?? '', $tables[$l['table_id']]->areaName ?? '',
                $l['status'], $l['product'], $l['options'], $l['quantity'],
                $money($l['unit_price'], $l['currency']), $money($l['line_total'], $l['currency']),
                number_format($l['tax_rate_basis_points'] / 100, 2, ',', ''), $money($l['line_tax'], $l['currency']), $l['currency'],
            ], $lines),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<string|int>>} */
    private function payments(CarbonImmutable $from, CarbonImmutable $to, \Closure $local, \Closure $money): array
    {
        $rows = $this->collections->paymentRows($from, $to);
        $names = $this->users->names(Ids::of(array_column($rows, 'received_by')));

        return [
            ['Date', 'Addition', 'Mode', 'Statut', 'Montant', 'Pourboire', 'Remboursé', 'Référence', 'Encaissé par', 'Devise'],
            array_map(fn (array $r): array => [
                $local($r['paid_at']), $r['invoice_number'], $r['method'], $r['status'],
                $money($r['amount'], $r['currency']), $money($r['tip'], $r['currency']), $money($r['refunded'], $r['currency']),
                $r['reference'] ?? '', $r['received_by'] === null ? '' : ($names[$r['received_by']] ?? ''), $r['currency'],
            ], $rows),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<string|int>>} */
    private function cashSessions(CarbonImmutable $from, CarbonImmutable $to, \Closure $local): array
    {
        $currency = $this->establishments->find($this->tenant->requireEstablishmentId())->currency ?? 'XAF';
        $m = fn (int $amount): string => Money::of($amount, $currency)->toDecimalString();

        return [
            ['Clôturée le', 'Attendu', 'Compté', 'Écart', 'Commentaire'],
            array_map(fn (array $s): array => [
                $local($s['closed_at']), $m($s['expected']), $m($s['counted']), $m($s['discrepancy']), $s['note'] ?? '',
            ], $this->cash->closedBetween($from, $to)),
        ];
    }

    /** @param list<string|int> $cells */
    private static function line(array $cells): string
    {
        return implode(';', array_map(function (string|int $cell): string {
            $value = (string) $cell;

            // Injection de formules : une cellule ne commence jamais par = + - @ (sauf nombre négatif).
            if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value)) {
                $value = "'".$value;
            }

            return '"'.str_replace('"', '""', $value).'"';
        }, $cells));
    }

    /** @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} */
    private function bounds(string $fromDate, string $toDate): array
    {
        $id = $this->tenant->requireEstablishmentId();
        $tz = $this->establishments->find($id)->timezone ?? 'UTC';
        $cutoff = $this->establishments->settings($id)->businessDayCutoff;

        return [
            $tz,
            CarbonImmutable::parse("{$fromDate} {$cutoff}", $tz)->utc(),
            CarbonImmutable::parse("{$toDate} {$cutoff}", $tz)->addDay()->utc(),
        ];
    }
}
