<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use Closure;

/**
 * Quantités de stock exactes (R164) : décimal à 3 décimales au plus (« 1,5 » kg),
 * stocké en millièmes d'unité (entier). Jamais de flottant.
 */
final readonly class Quantity
{
    public const UNITS = ['piece', 'g', 'kg', 'ml', 'l'];

    private const PATTERN = '/^(\d{1,12})(?:[.,](\d{1,3}))?$/';

    public static function toMilli(string $decimal): ?int
    {
        if (preg_match(self::PATTERN, trim($decimal), $m) !== 1) {
            return null;
        }

        return (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0');
    }

    public static function toDecimal(int $milli): string
    {
        $negative = $milli < 0;
        $abs = abs($milli);
        $whole = intdiv($abs, 1000);
        $fraction = rtrim(str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT), '0');

        return ($negative ? '-' : '').$whole.($fraction === '' ? '' : '.'.$fraction);
    }

    /** Règle de validation : quantité décimale exacte, positive (ou nulle si permis). */
    public static function rule(bool $allowZero = false): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($allowZero): void {
            $milli = is_string($value) || is_int($value) ? self::toMilli((string) $value) : null;

            if ($milli === null) {
                $fail('Saisissez une quantité (ex. « 12 » ou « 1,5 »), avec 3 décimales au plus.');
            } elseif (! $allowZero && $milli === 0) {
                $fail('La quantité doit être supérieure à zéro.');
            }
        };
    }
}
