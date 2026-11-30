<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Encaissements pour la caisse et les rapports (docs/11-finance.md R142, R144). */
interface CollectionStats
{
    /**
     * Paiements confirmés rattachés à une session de caisse, par mode.
     *
     * @return array{by_method: array<string, array{count: int, amount: int}>, tips: int, refunds: int, voided: int}
     */
    public function forCashSession(string $cashSessionId): array;

    /**
     * Encaissements d'une période (bornes UTC, fin exclue), contexte tenant.
     *
     * @return array{collected: int, tips: int, refunds: array{count: int, amount: int}, voided: array{count: int, amount: int}, by_method: array<string, array{count: int, amount: int}>}
     */
    public function forPeriod(\DateTimeInterface $from, \DateTimeInterface $to): array;

    /** Restant dû à l'instant : soldes positifs des additions ouvertes (R144). */
    public function openBalance(): int;

    /**
     * Commandes déjà rattachées à une addition, parmi celles indiquées.
     *
     * @param  list<string>  $orderIds
     * @return list<string>
     */
    public function invoicedOrderIds(array $orderIds): array;
}
