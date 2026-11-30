<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use DateTimeImmutable;

/**
 * Journée d'exploitation (R76) : avant l'heure de bascule (05:00 par défaut), on
 * appartient encore à la soirée de la veille — une commande de 02:00 dans une
 * boîte de nuit est comptée avec celles de la veille.
 */
final class BusinessDay
{
    /** @param DateTimeImmutable $at instant déjà converti dans le fuseau de l'établissement */
    public static function dateFor(DateTimeImmutable $at, string $cutoff): string
    {
        return $at->format('H:i') < $cutoff
            ? $at->modify('-1 day')->format('Y-m-d')
            : $at->format('Y-m-d');
    }
}
