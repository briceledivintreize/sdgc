<?php

declare(strict_types=1);

use App\Modules\PricingTaxes\Services\BasisPointTaxCalculator;
use App\Support\Money\Money;

/*
| Calcul de taxe — règle R59 (décision D2 : prix TTC par défaut).
*/

it('extrait la taxe incluse d’un prix TTC', function (int $amount, int $rate, int $expectedTax): void {
    $tax = (new BasisPointTaxCalculator)->taxFor(Money::of($amount, 'XAF'), $rate, pricesIncludeTax: true);

    expect($tax->amount)->toBe($expectedTax);
})->with([
    // 11925 TTC à 19,25 % : 10000 HT + 1925 de taxe.
    [11925, 1925, 1925],
    // 6500 TTC à 19,25 % : 6500 × 1925 / 11925 = 1049,27… → 1049.
    [6500, 1925, 1049],
    // 1180 TTC à 18 % : 180.
    [1180, 1800, 180],
]);

it('ajoute la taxe à un prix HT', function (int $amount, int $rate, int $expectedTax): void {
    $tax = (new BasisPointTaxCalculator)->taxFor(Money::of($amount, 'EUR'), $rate, pricesIncludeTax: false);

    expect($tax->amount)->toBe($expectedTax);
})->with([
    [10000, 2000, 2000],
    // 1250 × 5,5 % = 68,75 → 69 (moitié vers le haut).
    [1250, 550, 69],
    // 1250 × 10 % = 125.
    [1250, 1000, 125],
]);

it('arrondit la moitié vers le haut, en entiers exacts', function (): void {
    $calculator = new BasisPointTaxCalculator;

    // 50 × 1 % = 0,5 → 1 ; 49 × 1 % = 0,49 → 0.
    expect($calculator->taxFor(Money::of(50, 'XAF'), 100, false)->amount)->toBe(1)
        ->and($calculator->taxFor(Money::of(49, 'XAF'), 100, false)->amount)->toBe(0);
});

it('vaut zéro sans taux ou sans montant', function (): void {
    $calculator = new BasisPointTaxCalculator;

    expect($calculator->taxFor(Money::of(5000, 'XAF'), 0, true)->isZero())->toBeTrue()
        ->and($calculator->taxFor(Money::zero('XAF'), 1925, true)->isZero())->toBeTrue();
});

it('refuse un taux hors limites ou un montant négatif', function (int $amount, int $rate): void {
    (new BasisPointTaxCalculator)->taxFor(Money::of($amount, 'XAF'), $rate, true);
})->throws(InvalidArgumentException::class)->with([[100, -1], [100, 10_001], [-100, 1925]]);

it('conserve la devise du montant', function (): void {
    expect((new BasisPointTaxCalculator)->taxFor(Money::of(1000, 'EUR'), 2000, false)->currency->code)->toBe('EUR');
});
