<?php

declare(strict_types=1);

namespace App\Modules\KitchenBar\Contracts;

/**
 * Accès du personnel aux postes de préparation (docs/09-operations-temps-reel.md
 * R97). Utilisé par l'API des postes ET par l'autorisation des canaux temps réel :
 * les deux appliquent donc exactement la même règle (cahier §15.3).
 *
 * L'appelant garantit que l'établissement est accessible à l'utilisateur.
 */
interface StationAccess
{
    /**
     * Postes consultables. null : tous les postes (permission kds.all_stations).
     * Liste vide : aucun poste (pas d'orders.view, ou aucune attribution).
     *
     * @return list<string>|null
     */
    public function viewableStationIds(string $userId, string $establishmentId): ?array;

    public function canView(string $userId, string $establishmentId, string $stationId): bool;

    /** Consulter le poste ET y agir (kds.operate). */
    public function canOperate(string $userId, string $establishmentId, string $stationId): bool;

    /**
     * Personnel attribué à un poste (notifications ciblées, R124).
     *
     * @return list<string>
     */
    public function assignedUserIds(string $establishmentId, string $stationId): array;
}
