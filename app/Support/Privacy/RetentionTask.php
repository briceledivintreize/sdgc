<?php

declare(strict_types=1);

namespace App\Support\Privacy;

/**
 * Tâche de conservation d'un module (docs/15, R188) : chaque module efface ses propres
 * données personnelles. Les implémentations sont étiquetées RetentionTask::TAG dans le
 * conteneur ; la commande sgdc:data:retention les exécute toutes.
 */
interface RetentionTask
{
    public const TAG = 'privacy.retention';

    /** Nom stable de la catégorie traitée (journal R189). */
    public function name(): string;

    /**
     * Anonymise ou supprime ce qui a dépassé son échéance. Idempotent.
     *
     * @return int nombre d'enregistrements traités (ou qui le seraient, en simulation)
     */
    public function run(RetentionPolicy $policy, bool $dryRun): int;
}
