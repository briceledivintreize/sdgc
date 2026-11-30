<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Services;

use App\Modules\PricingTaxes\Contracts\TaxRules;
use App\Modules\PricingTaxes\Models\TaxRule;

final class EloquentTaxRules implements TaxRules
{
    public function isAssignable(string $taxRuleId): bool
    {
        return TaxRule::query()->whereKey($taxRuleId)->where('status', 'active')->exists();
    }

    public function rateFor(?string $taxRuleId): int
    {
        $rule = ($taxRuleId !== null ? TaxRule::query()->whereKey($taxRuleId)->first() : null)
            ?? TaxRule::query()->where('is_default', true)->first();

        return $rule === null ? 0 : $rule->rate_basis_points;
    }
}
