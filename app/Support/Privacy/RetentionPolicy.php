<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use Carbon\CarbonImmutable;

/**
 * Échéances de conservation des données personnelles des clients (docs/15, R185, R187).
 * Les durées ont un plancher de 7 jours : une erreur de configuration ne peut pas tout effacer.
 */
final readonly class RetentionPolicy
{
    public const MINIMUM_DAYS = 7;

    public function __construct(
        /** Données personnelles antérieures à cette date : anonymisées (R185). */
        public CarbonImmutable $customerDataBefore,
        /** Sessions client terminées ou expirées avant cette date : supprimées (R187). */
        public CarbonImmutable $sessionsBefore,
    ) {}

    public static function fromConfig(?CarbonImmutable $now = null): self
    {
        $now ??= CarbonImmutable::now('UTC');
        $days = fn (string $key, int $default): int => max(self::MINIMUM_DAYS, (int) config($key, $default));

        return new self(
            $now->subDays($days('operations.retention.customer_data_days', 90)),
            $now->subDays($days('operations.retention.customer_sessions_days', 30)),
        );
    }
}
