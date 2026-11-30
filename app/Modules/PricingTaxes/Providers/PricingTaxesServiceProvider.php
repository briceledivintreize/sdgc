<?php

declare(strict_types=1);

namespace App\Modules\PricingTaxes\Providers;

use App\Modules\PricingTaxes\Contracts\TaxCalculator;
use App\Modules\PricingTaxes\Contracts\TaxRules;
use App\Modules\PricingTaxes\Services\BasisPointTaxCalculator;
use App\Modules\PricingTaxes\Services\EloquentTaxRules;
use Illuminate\Support\ServiceProvider;

final class PricingTaxesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TaxCalculator::class, BasisPointTaxCalculator::class);
        $this->app->bind(TaxRules::class, EloquentTaxRules::class);
    }
}
