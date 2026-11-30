<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Solde d'une session de table, pour sa clôture (docs/11-finance.md R143). */
interface SessionBalances
{
    /**
     * Restant dû de la session : soldes des additions ouvertes et commandes facturables
     * non encore rattachées à une addition.
     *
     * @return array{unpaid: int, unbilled_orders: int, currency: string}
     */
    public function forTableSession(string $tableSessionId): array;
}
