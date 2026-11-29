<?php

declare(strict_types=1);

use App\Support\Money\Currency;
use App\Support\Money\CurrencyMismatch;
use App\Support\Money\Money;

describe('Currency', function (): void {
    it('connaît le nombre de décimales ISO 4217', function (string $code, int $units): void {
        expect(Currency::of($code)->minorUnits)->toBe($units);
    })->with([['XAF', 0], ['XOF', 0], ['EUR', 2], ['TND', 3]]);

    it('normalise le code', function (): void {
        expect(Currency::of(' xaf ')->code)->toBe('XAF');
    });

    it('refuse une devise inconnue plutôt que de deviner', function (): void {
        Currency::of('ZZZ');
    })->throws(InvalidArgumentException::class);
});

describe('Money', function (): void {
    it('additionne et soustrait en unités mineures entières', function (): void {
        $a = Money::of(1500, 'XAF');
        $b = Money::of(250, 'XAF');

        expect($a->add($b)->amount)->toBe(1750)
            ->and($a->subtract($b)->amount)->toBe(1250);
    });

    it('multiplie un prix unitaire par une quantité', function (): void {
        expect(Money::of(1250, 'EUR')->multiply(3)->amount)->toBe(3750);
    });

    it('fait la somme d’une liste de montants', function (): void {
        $total = Money::sum([Money::of(100, 'XAF'), Money::of(200, 'XAF'), Money::of(300, 'XAF')], 'XAF');

        expect($total->amount)->toBe(600);
    });

    it('interdit de mélanger deux devises', function (): void {
        Money::of(100, 'XAF')->add(Money::of(100, 'EUR'));
    })->throws(CurrencyMismatch::class);

    it('lève une exception en cas de dépassement au lieu de basculer en flottant', function (): void {
        Money::of(PHP_INT_MAX, 'XAF')->add(Money::of(1, 'XAF'));
    })->throws(OverflowException::class);

    it('lit une saisie décimale exacte', function (string $input, string $currency, int $expected): void {
        expect(Money::fromDecimal($input, $currency)->amount)->toBe($expected);
    })->with([
        ['1500', 'XAF', 1500],
        ['12.50', 'EUR', 1250],
        ['12,5', 'EUR', 1250],
        ['0.07', 'EUR', 7],
        ['-3.20', 'EUR', -320],
        ['0', 'EUR', 0],
    ]);

    it('refuse trop de décimales : aucun arrondi silencieux', function (): void {
        Money::fromDecimal('1500.5', 'XAF');
    })->throws(InvalidArgumentException::class);

    it('refuse une saisie qui n’est pas un nombre', function (string $input): void {
        Money::fromDecimal($input, 'EUR');
    })->throws(InvalidArgumentException::class)->with(['', 'abc', '1.2.3', '1e3', '12.']);

    it('produit une représentation décimale exacte', function (int $amount, string $currency, string $expected): void {
        expect(Money::of($amount, $currency)->toDecimalString())->toBe($expected);
    })->with([
        [1500, 'XAF', '1500'],
        [1250, 'EUR', '12.50'],
        [7, 'EUR', '0.07'],
        [-320, 'EUR', '-3.20'],
        [1234, 'TND', '1.234'],
    ]);

    it('compare des montants', function (): void {
        $a = Money::of(100, 'XAF');
        $b = Money::of(200, 'XAF');

        expect($a->lessThan($b))->toBeTrue()
            ->and($b->greaterThan($a))->toBeTrue()
            ->and($a->equals(Money::of(100, 'XAF')))->toBeTrue()
            ->and($a->equals(Money::of(100, 'XOF')))->toBeFalse()
            ->and(Money::zero('XAF')->isZero())->toBeTrue()
            ->and($a->negate()->isNegative())->toBeTrue();
    });

    it('se sérialise en JSON avec le montant entier et la devise', function (): void {
        expect(json_encode(Money::of(1250, 'EUR')))->toBe('{"amount":1250,"currency":"EUR"}');
    });

    it('formate pour l’affichage en français', function (): void {
        $formatted = Money::of(150000, 'XAF')->format('fr');

        // Les espaces insécables varient selon la version d'ICU : on les normalise.
        expect(preg_replace('/\s/u', ' ', $formatted))->toContain('150 000');
    });
});
