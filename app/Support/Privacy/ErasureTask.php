<?php

declare(strict_types=1);

namespace App\Support\Privacy;

/**
 * Effacement sur demande d'un client (docs/15 R197) : chaque module efface ses propres
 * données personnelles pour le périmètre donné. Implémentations étiquetées ErasureTask::TAG.
 */
interface ErasureTask
{
    public const TAG = 'privacy.erasure';

    /** Nom stable de la catégorie (compte rendu et journal d'audit). */
    public function name(): string;

    /** @return int nombre d'enregistrements modifiés ou supprimés */
    public function erase(ErasureScope $scope): int;
}
