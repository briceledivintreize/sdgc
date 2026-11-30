<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Contracts;

/**
 * Caisse de l'établissement du contexte tenant (cahier §9.4 ; R137 à R141). À appeler
 * DANS la transaction de l'opération financière.
 */
interface CashDrawer
{
    /**
     * Session ouverte, verrouillée jusqu'à la fin de la transaction : elle ne peut pas
     * être clôturée pendant l'enregistrement d'un paiement. null si la caisse est fermée.
     */
    public function lockOpenSessionId(): ?string;

    /**
     * Mouvement automatique (encaissement, annulation, remboursement).
     *
     * @param  'payment_in'|'payment_void'|'refund_out'  $type
     */
    public function record(string $sessionId, string $type, int $amount, string $referenceType, string $referenceId, string $userId, ?string $reason = null): void;
}
