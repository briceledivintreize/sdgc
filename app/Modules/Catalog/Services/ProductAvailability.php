<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use DateTimeImmutable;

/**
 * Un produit est-il commandable à cet instant, dans cette zone ? (R49 à R51)
 * Logique pure, sans base de données : testée unitairement.
 */
final class ProductAvailability
{
    public const AVAILABLE = 'available';

    public const NOT_PUBLISHED = 'not_published';

    public const SOLD_OUT = 'sold_out';

    public const CATEGORY_HIDDEN = 'category_hidden';

    public const OUTSIDE_HOURS = 'outside_hours';

    public const AREA_NOT_ALLOWED = 'area_not_allowed';

    /**
     * @param  list<array{weekday: int, starts_at: string, ends_at: string}>  $windows  heures « HH:MM » dans le fuseau de l'établissement
     * @param  list<string>  $allowedAreaIds  vide = toutes les zones
     * @param  DateTimeImmutable  $at  instant déjà converti dans le fuseau de l'établissement
     * @return string self::AVAILABLE ou la raison de l'indisponibilité
     */
    public static function check(
        string $status,
        bool $categoriesActive,
        array $windows,
        array $allowedAreaIds,
        DateTimeImmutable $at,
        ?string $areaId = null,
    ): string {
        return match (true) {
            $status === 'hidden' => self::NOT_PUBLISHED,
            $status === 'sold_out' => self::SOLD_OUT,
            ! $categoriesActive => self::CATEGORY_HIDDEN,
            ! self::withinWindows($windows, $at) => self::OUTSIDE_HOURS,
            $areaId !== null && $allowedAreaIds !== [] && ! in_array($areaId, $allowedAreaIds, true) => self::AREA_NOT_ALLOWED,
            default => self::AVAILABLE,
        };
    }

    /**
     * R50 : sans plage, disponible à toute heure. Une fin antérieure au début
     * franchit minuit et appartient au jour de début (vendredi 22:00 → 04:00).
     *
     * @param  list<array{weekday: int, starts_at: string, ends_at: string}>  $windows
     */
    public static function withinWindows(array $windows, DateTimeImmutable $at): bool
    {
        if ($windows === []) {
            return true;
        }

        $today = (int) $at->format('N');
        $yesterday = $today === 1 ? 7 : $today - 1;
        $now = $at->format('H:i');

        foreach ($windows as $window) {
            $start = substr($window['starts_at'], 0, 5);
            $end = substr($window['ends_at'], 0, 5);

            if ($start < $end) {
                if ($window['weekday'] === $today && $now >= $start && $now < $end) {
                    return true;
                }

                continue;
            }

            // Plage qui franchit minuit.
            if (($window['weekday'] === $today && $now >= $start) || ($window['weekday'] === $yesterday && $now < $end)) {
                return true;
            }
        }

        return false;
    }
}
