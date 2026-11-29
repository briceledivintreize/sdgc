<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Contracts;

interface TableSessions
{
    /**
     * Session ouverte de la table, s'il y en a exactement une. Si le partage est
     * activé et que plusieurs sessions sont ouvertes, renvoie null : le
     * rattachement se décidera à la commande (Phase 4).
     */
    public function currentOpenSessionId(string $tableId): ?string;
}
