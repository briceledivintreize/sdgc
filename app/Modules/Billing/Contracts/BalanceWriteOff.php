<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Clôture d'une table en laissant un solde (§9.3 ; R143). */
interface BalanceWriteOff
{
    /**
     * Prépare les additions manquantes de la session, puis y inscrit le motif. Les
     * additions restent ouvertes et comptent dans le « restant dû ». À appeler DANS la
     * transaction de la clôture.
     */
    public function leaveBalance(string $tableSessionId, string $userId, string $reason): void;
}
