<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Data;

/**
 * Paramètres configurables d'un établissement (cahier §19).
 * Stockés dans establishments.settings (JSONB). Toute valeur absente ou invalide
 * retombe sur sa valeur par défaut : « chaque paramètre doit avoir une valeur par
 * défaut raisonnable et une validation métier ».
 *
 * Chaque phase y ajoute ses paramètres (docs/06-salle-tables-qr.md §4…).
 */
final readonly class EstablishmentSettings
{
    public const STATUS_AFTER_CLOSE = ['available', 'cleaning'];

    public function __construct(
        /** R28 : plusieurs sessions ouvertes sur une même table. */
        public bool $allowSharedTableSessions = false,
        /** R29 : statut de la table après clôture de sa session. */
        public string $tableStatusAfterClose = 'available',
    ) {}

    /** @param array<mixed> $raw */
    public static function fromArray(array $raw): self
    {
        $tables = is_array($raw['tables'] ?? null) ? $raw['tables'] : [];
        $defaults = new self;

        $statusAfterClose = $tables['status_after_close'] ?? null;

        return new self(
            allowSharedTableSessions: is_bool($tables['allow_shared_sessions'] ?? null)
                ? $tables['allow_shared_sessions']
                : $defaults->allowSharedTableSessions,
            tableStatusAfterClose: in_array($statusAfterClose, self::STATUS_AFTER_CLOSE, true)
                ? $statusAfterClose
                : $defaults->tableStatusAfterClose,
        );
    }

    /** @return array{tables: array{allow_shared_sessions: bool, status_after_close: string}} */
    public function toArray(): array
    {
        return [
            'tables' => [
                'allow_shared_sessions' => $this->allowSharedTableSessions,
                'status_after_close' => $this->tableStatusAfterClose,
            ],
        ];
    }

    /** @param array<mixed> $changes */
    public function merge(array $changes): self
    {
        return self::fromArray(array_replace_recursive($this->toArray(), $changes));
    }
}
