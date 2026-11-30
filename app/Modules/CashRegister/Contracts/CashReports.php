<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Contracts;

use DateTimeInterface;

/** Écarts de caisse pour les rapports (docs/11-finance.md R144). */
interface CashReports
{
    /**
     * Sessions clôturées dans l'intervalle (fin exclue), contexte tenant.
     *
     * @return list<array{id: string, closed_at: string, expected: int, counted: int, discrepancy: int, note: string|null}>
     */
    public function closedBetween(DateTimeInterface $from, DateTimeInterface $to): array;

    /** La caisse est-elle ouverte ? */
    public function isOpen(): bool;
}
