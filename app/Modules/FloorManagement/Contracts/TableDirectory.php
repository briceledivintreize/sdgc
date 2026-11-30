<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Contracts;

use App\Modules\FloorManagement\Data\TableData;

interface TableDirectory
{
    /** Table de l'établissement du contexte tenant courant. */
    public function find(string $tableId): ?TableData;

    /**
     * Recherche HORS contexte tenant. À n'appeler qu'avec un identifiant obtenu
     * d'une source déjà vérifiée (ex. jeton QR secret validé), jamais avec une
     * valeur fournie par le navigateur.
     */
    public function findTrusted(string $tableId): ?TableData;

    /** @return list<string> identifiants des tables de l'établissement du contexte */
    public function idsInContext(): array;

    /**
     * @param  list<string>  $areaIds
     * @return list<string> zones de l'établissement du contexte parmi celles demandées
     */
    public function existingAreaIds(array $areaIds): array;

    /**
     * Tables du contexte tenant, en une requête (listes de commandes).
     *
     * @param  list<string>  $tableIds
     * @return array<string, TableData> indexé par identifiant
     */
    public function findMany(array $tableIds): array;
}
