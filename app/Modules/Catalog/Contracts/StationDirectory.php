<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Data\StationData;

/** Postes de préparation de l'établissement du contexte tenant (R55 à R57). */
interface StationDirectory
{
    /** @return list<StationData> dans l'ordre d'affichage */
    public function all(): array;

    public function find(string $stationId): ?StationData;

    /** Poste par défaut actif, s'il existe (R56). */
    public function defaultStation(): ?StationData;
}
