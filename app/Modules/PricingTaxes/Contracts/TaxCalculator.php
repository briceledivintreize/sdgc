<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Contracts;

use App\Support\Money\Money;

/**
 * Calcul de la taxe d'une ligne (docs/07-catalogue.md R59).
 *  - prix TTC : taxe = arrondi(montant × taux ÷ (1 + taux)) — la taxe est incluse ;
 *  - prix HT  : taxe = arrondi(montant × taux) — la taxe s'ajoute.
 * Arrondi par ligne, au plus proche, moitié vers le haut, en unité mineure.
 */
interface TaxCalculator
{
    public function taxFor(Money $lineAmount, int $rateBasisPoints, bool $pricesIncludeTax): Money;
}
