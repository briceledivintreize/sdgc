<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Contracts;

use App\Support\Errors\BusinessRuleViolation;

interface TableSessions
{
    /**
     * Session ouverte de la table, s'il y en a exactement une. Si le partage est
     * activé et que plusieurs sessions sont ouvertes, renvoie null : le
     * rattachement se décidera à la commande.
     */
    public function currentOpenSessionId(string $tableId): ?string;

    /**
     * R77 : session de table à laquelle rattacher une commande. À appeler DANS la
     * transaction de la commande (verrou sur la table) :
     *  - la session préférée (celle de la session client) si elle est encore ouverte ;
     *  - sinon la seule session ouverte de la table ;
     *  - sinon une nouvelle session est ouverte et la table passe « occupée ».
     *
     * @throws BusinessRuleViolation table hors service (table_unavailable)
     */
    public function ensureOpenForOrder(string $tableId, ?string $preferredSessionId): string;

    /** Serveur responsable de la session de table (R27), s'il y en a un (contexte tenant). */
    public function responsibleUserId(string $tableSessionId): ?string;

    /**
     * Sessions ouvertes de l'établissement du contexte (écran de caisse, R129).
     *
     * @return list<array{id: string, table_id: string, opened_at: string}>
     */
    public function openSessions(): array;

    /** Tables occupées (une session ouverte au moins), tableau de bord R145. */
    public function occupiedTableCount(): int;
}
