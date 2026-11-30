<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Services;

use App\Modules\PricingTaxes\Contracts\TaxCalculator;
use App\Support\Money\Money;
use InvalidArgumentException;

/**
 * Calcul exact en entiers (aucun flottant) : arrondi « moitié vers le haut » par
 * division entière, sur des montants positifs ou nuls.
 */
final class BasisPointTaxCalculator implements TaxCalculator
{
    public function taxFor(Money $lineAmount, int $rateBasisPoints, bool $pricesIncludeTax): Money
    {
        if ($rateBasisPoints < 0 || $rateBasisPoints > 10_000) {
            throw new InvalidArgumentException('Taux de taxe hors limites (0 à 10 000 points de base).');
        }

        if ($lineAmount->isNegative()) {
            throw new InvalidArgumentException('Le montant d’une ligne ne peut pas être négatif.');
        }

        if ($rateBasisPoints === 0 || $lineAmount->isZero()) {
            return Money::zero($lineAmount->currency);
        }

        $numerator = $lineAmount->amount * $rateBasisPoints;
        $denominator = $pricesIncludeTax ? 10_000 + $rateBasisPoints : 10_000;

        // Arrondi au plus proche, moitié vers le haut : floor((2n + d) / 2d).
        return Money::of(intdiv(2 * $numerator + $denominator, 2 * $denominator), $lineAmount->currency);
    }
}
