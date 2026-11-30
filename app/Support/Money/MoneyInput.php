<?php

declare(strict_types=1);

namespace App\Support\Money;

use Closure;
use InvalidArgumentException;
use Throwable;

/**
 * Saisie d'un montant décimal (« 6500 », « 12,50 ») : validation exacte, sans arrondi
 * silencieux (R47), puis conversion en unité mineure.
 */
final readonly class MoneyInput
{
    /** Règle de validation Laravel : montant décimal exact, positif (ou nul si permis). */
    public static function rule(string $currency, bool $allowZero = false): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($currency, $allowZero): void {
            if (! is_string($value) && ! is_int($value)) {
                $fail('Saisissez un montant (ex. « 6500 » ou « 12.50 »).');

                return;
            }

            try {
                $money = Money::fromDecimal((string) $value, $currency);
            } catch (Throwable $e) {
                $fail($e instanceof InvalidArgumentException ? $e->getMessage() : 'Montant invalide.');

                return;
            }

            if ($money->isNegative() || (! $allowZero && $money->isZero())) {
                $fail($allowZero ? 'Le montant ne peut pas être négatif.' : 'Le montant doit être supérieur à zéro.');
            }
        };
    }

    public static function toMinor(mixed $value, string $currency): int
    {
        return Money::fromDecimal(is_scalar($value) ? (string) $value : '0', $currency)->amount;
    }
}
