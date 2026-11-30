<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Contracts;

/**
 * Indicateurs issus des commandes (docs/11-finance.md R144, R145), pour l'établissement
 * du contexte tenant, hors commandes de test. Les dates sont des journées
 * d'exploitation (R76), bornes incluses, au format Y-m-d.
 */
interface SalesStats
{
    /**
     * @return array{
     *     created: array{count: int, amount: int},
     *     rejected: array{count: int, amount: int},
     *     cancelled: array{count: int, amount: int},
     *     delivered: array{count: int, amount: int},
     *     closed: array{count: int, amount: int},
     *     billable: array{count: int, amount: int, tax: int, discount: int}
     * }
     */
    public function summary(string $fromDate, string $toDate): array;

    /**
     * Lignes non annulées des commandes facturables, par produit.
     *
     * @return list<array{product_id: string|null, name: array<string, string>, quantity: int, amount: int}>
     */
    public function byProduct(string $fromDate, string $toDate): array;

    /**
     * Commandes facturables non clôturées (toutes journées), pour le « restant dû ».
     *
     * @return array<string, int> commande => total
     */
    public function openBillableTotals(): array;

    /**
     * Tableau de bord (R145) : commandes en cours par colonne, en retard, servies du jour.
     *
     * @return array{incoming: int, preparing: int, ready: int, delivered_today: int, late: int}
     */
    public function operations(string $businessDate): array;

    /**
     * Activité des postes d'une journée : tickets et temps moyen de préparation (secondes).
     *
     * @return list<array{station: string, tickets: int, ready: int, average_seconds: int|null}>
     */
    public function stationActivity(string $businessDate): array;

    /**
     * Livraisons par serveur d'une journée.
     *
     * @return array<string, int> membre => commandes servies
     */
    public function waiterActivity(string $businessDate): array;

    /**
     * R169 : indicateurs de performance d'une période.
     *
     * @return array{
     *     orders: int,
     *     average_acceptance_seconds: int|null,
     *     average_preparation_seconds: int|null,
     *     average_service_seconds: int|null,
     *     rejected_or_cancelled: int,
     *     billable: int,
     *     with_issue: int,
     *     late: int,
     *     table_sessions: int,
     *     by_day: list<array{date: string, orders: int, gross: int}>,
     *     by_hour: list<array{hour: int, orders: int}>
     * }
     */
    public function performance(string $fromDate, string $toDate, string $timezone): array;

    /**
     * R170 : lignes vendues (commandes facturables, lignes non annulées), sans donnée
     * personnelle des clients.
     *
     * @return list<array{business_date: string, number: string, submitted_at: string, table_id: string, status: string, product: string, options: string, quantity: int, unit_price: int, line_total: int, tax_rate_basis_points: int, line_tax: int, currency: string}>
     */
    public function exportLines(string $fromDate, string $toDate): array;
}
