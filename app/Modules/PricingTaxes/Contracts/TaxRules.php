<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Contracts;

/** Règles de taxe de l'établissement du contexte tenant. */
interface TaxRules
{
    /** R60 : seule une règle active peut être attribuée à un produit. */
    public function isAssignable(string $taxRuleId): bool;

    /** Taux applicable (points de base) : règle donnée, sinon règle par défaut, sinon 0 (R58). */
    public function rateFor(?string $taxRuleId): int;
}
