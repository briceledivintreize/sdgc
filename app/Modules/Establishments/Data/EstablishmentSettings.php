<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Data;

/**
 * Paramètres configurables d'un établissement (cahier §19).
 * Stockés dans establishments.settings (JSONB). Toute valeur absente ou invalide
 * retombe sur sa valeur par défaut : « chaque paramètre doit avoir une valeur par
 * défaut raisonnable et une validation métier ».
 *
 * Chaque phase y ajoute ses paramètres (docs/06 §4, docs/07 §4…).
 */
final readonly class EstablishmentSettings
{
    public const STATUS_AFTER_CLOSE = ['available', 'cleaning'];

    public function __construct(
        /** R28 : plusieurs sessions ouvertes sur une même table. */
        public bool $allowSharedTableSessions = false,
        /** R29 : statut de la table après clôture de sa session. */
        public string $tableStatusAfterClose = 'available',
        /** R59 / décision D2 : prix affichés taxes comprises (TTC). */
        public bool $pricesIncludeTax = true,
    ) {}

    /** @param array<mixed> $raw */
    public static function fromArray(array $raw): self
    {
        $tables = is_array($raw['tables'] ?? null) ? $raw['tables'] : [];
        $pricing = is_array($raw['pricing'] ?? null) ? $raw['pricing'] : [];
        $defaults = new self;

        $statusAfterClose = $tables['status_after_close'] ?? null;

        return new self(
            allowSharedTableSessions: is_bool($tables['allow_shared_sessions'] ?? null)
                ? $tables['allow_shared_sessions']
                : $defaults->allowSharedTableSessions,
            tableStatusAfterClose: in_array($statusAfterClose, self::STATUS_AFTER_CLOSE, true)
                ? $statusAfterClose
                : $defaults->tableStatusAfterClose,
            pricesIncludeTax: is_bool($pricing['prices_include_tax'] ?? null)
                ? $pricing['prices_include_tax']
                : $defaults->pricesIncludeTax,
        );
    }

    /**
     * @return array{
     *     tables: array{allow_shared_sessions: bool, status_after_close: string},
     *     pricing: array{prices_include_tax: bool}
     * }
     */
    public function toArray(): array
    {
        return [
            'tables' => [
                'allow_shared_sessions' => $this->allowSharedTableSessions,
                'status_after_close' => $this->tableStatusAfterClose,
            ],
            'pricing' => [
                'prices_include_tax' => $this->pricesIncludeTax,
            ],
        ];
    }

    /** @param array<mixed> $changes */
    public function merge(array $changes): self
    {
        return self::fromArray(array_replace_recursive($this->toArray(), $changes));
    }
}
