<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use JsonSerializable;
use NumberFormatter;
use OverflowException;

/**
 * Montant monétaire immuable, stocké en ENTIER dans l'unité mineure de la devise
 * (ex. 1 500 XAF => 1500 ; 12,50 EUR => 1250). Aucun flottant n'est jamais utilisé
 * (docs/01-architecture.md §8).
 */
final readonly class Money implements JsonSerializable
{
    private function __construct(
        public int $amount,
        public Currency $currency,
    ) {}

    public static function of(int $minorAmount, Currency|string $currency): self
    {
        return new self($minorAmount, $currency instanceof Currency ? $currency : Currency::of($currency));
    }

    public static function zero(Currency|string $currency): self
    {
        return self::of(0, $currency);
    }

    /**
     * Construit un montant depuis une chaîne décimale saisie (« 12.50 », « 1500 »).
     * Refuse plus de décimales que la devise n'en autorise : pas d'arrondi silencieux.
     */
    public static function fromDecimal(string $decimal, Currency|string $currency): self
    {
        $currency = $currency instanceof Currency ? $currency : Currency::of($currency);
        $value = str_replace(',', '.', trim($decimal));

        if (preg_match('/^(-)?(\d+)(?:\.(\d+))?$/', $value, $m) !== 1) {
            throw new InvalidArgumentException("Montant invalide : « {$decimal} ».");
        }

        $fraction = $m[3] ?? '';

        if (strlen($fraction) > $currency->minorUnits) {
            throw new InvalidArgumentException(
                "Le montant « {$decimal} » a trop de décimales pour la devise {$currency->code} (maximum {$currency->minorUnits})."
            );
        }

        $digits = ltrim($m[2].str_pad($fraction, $currency->minorUnits, '0'), '0');
        $digits = $digits === '' ? '0' : $digits;

        if (strlen($digits) > 18) {
            throw new OverflowException("Montant trop élevé : « {$decimal} ».");
        }

        $amount = (int) $digits;

        return new self($m[1] === '-' ? -$amount : $amount, $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->amount + $other->amount), $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->amount - $other->amount), $this->currency);
    }

    /** Multiplication par une quantité entière (prix unitaire × quantité). */
    public function multiply(int $factor): self
    {
        return new self(self::checked($this->amount * $factor), $this->currency);
    }

    public function negate(): self
    {
        return new self(self::checked(-$this->amount), $this->currency);
    }

    /** @param  iterable<self>  $amounts */
    public static function sum(iterable $amounts, Currency|string $currency): self
    {
        $total = self::zero($currency);

        foreach ($amounts as $amount) {
            $total = $total->add($amount);
        }

        return $total;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->amount === $other->amount;
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount <=> $other->amount;
    }

    public function greaterThan(self $other): bool
    {
        return $this->compareTo($other) > 0;
    }

    public function lessThan(self $other): bool
    {
        return $this->compareTo($other) < 0;
    }

    /** Représentation décimale exacte, sans séparateur de milliers (« 1500 », « 12.50 »). */
    public function toDecimalString(): string
    {
        $units = $this->currency->minorUnits;
        $absolute = (string) abs($this->amount);
        $sign = $this->amount < 0 ? '-' : '';

        if ($units === 0) {
            return $sign.$absolute;
        }

        $absolute = str_pad($absolute, $units + 1, '0', STR_PAD_LEFT);

        return $sign.substr($absolute, 0, -$units).'.'.substr($absolute, -$units);
    }

    /** Affichage localisé (ex. « 1 500 FCFA »). Réservé à l'affichage : jamais pour un calcul. */
    public function format(string $locale = 'fr'): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $this->currency->minorUnits);
        $formatted = $formatter->formatCurrency((float) $this->toDecimalString(), $this->currency->code);

        return $formatted === false ? $this->toDecimalString().' '.$this->currency->code : $formatted;
    }

    /**
     * Forme exposée par l'API : entier en unité mineure, plus sa forme décimale
     * pour l'affichage (le navigateur ne calcule jamais).
     *
     * @return array{amount: int, currency: string, decimal: string}
     */
    public function toApi(): array
    {
        return ['amount' => $this->amount, 'currency' => $this->currency->code, 'decimal' => $this->toDecimalString()];
    }

    /** @return array{amount: int, currency: string} */
    public function jsonSerialize(): array
    {
        return ['amount' => $this->amount, 'currency' => $this->currency->code];
    }

    private function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }

    /** PHP convertit silencieusement un dépassement d'entier en flottant : on l'interdit. */
    private static function checked(int|float $result): int
    {
        if (! is_int($result)) {
            throw new OverflowException('Dépassement de capacité sur un montant.');
        }

        return $result;
    }
}
