<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Contracts;

/** Commandes vues depuis la salle (plan de salle, clôture de session ; R126, R127). */
interface TableOrders
{
    /** Commandes en cours (ni servies, ni refusées, ni annulées, ni clôturées) d'une session de table. */
    public function activeOrderCountForSession(string $tableSessionId): int;

    /**
     * Activité par table, pour l'établissement du contexte tenant.
     *
     * @return array<string, array{active_orders: int, ready_items: int, open_issues: int}>
     */
    public function activityByTable(): array;
}
