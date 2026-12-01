<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * Devise ISO 4217 et nombre de décimales de son unité mineure.
 *
 * La liste est volontairement fermée : une devise inconnue lève une exception
 * plutôt que de deviner un nombre de décimales (cohérence financière, §0.1 r.11).
 * Ajouter une devise = ajouter une ligne ici, avec son exposant ISO 4217.
 */
final readonly class Currency
{
    /** @var array<string, int> code ISO 4217 => nombre de décimales */
    private const MINOR_UNITS = [
        'XAF' => 0, // Franc CFA (CEMAC)
        'XOF' => 0, // Franc CFA (UEMOA)
        'GNF' => 0,
        'RWF' => 0,
        'EUR' => 2,
        'USD' => 2,
        'GBP' => 2,
        'CHF' => 2,
        'CAD' => 2,
        'MAD' => 2,
        'DZD' => 2,
        'NGN' => 2,
        'GHS' => 2,
        // Afrique de l'Ouest (décision D2) : Cap-Vert, Gambie, Liberia, Mauritanie, Sierra Leone.
        'CVE' => 2,
        'GMD' => 2,
        'LRD' => 2,
        'MRU' => 2,
        'SLE' => 2,
        'KES' => 2,
        'CDF' => 2,
        'TND' => 3,
    ];

    private function __construct(
        public string $code,
        public int $minorUnits,
    ) {}

    public static function of(string $code): self
    {
        $normalized = strtoupper(trim($code));

        if (! array_key_exists($normalized, self::MINOR_UNITS)) {
            throw new InvalidArgumentException("Devise non prise en charge : « {$code} ».");
        }

        return new self($normalized, self::MINOR_UNITS[$normalized]);
    }

    public static function isSupported(string $code): bool
    {
        return array_key_exists(strtoupper(trim($code)), self::MINOR_UNITS);
    }

    /** @return list<string> */
    public static function supportedCodes(): array
    {
        return array_keys(self::MINOR_UNITS);
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
