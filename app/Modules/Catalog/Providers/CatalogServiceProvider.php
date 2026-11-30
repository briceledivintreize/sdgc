<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Providers;

use App\Modules\Catalog\Contracts\CatalogReader;
use App\Modules\Catalog\Contracts\CatalogStats;
use App\Modules\Catalog\Services\EloquentCatalogReader;
use App\Modules\Catalog\Services\EloquentCatalogStats;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CatalogStats::class, EloquentCatalogStats::class);
        $this->app->bind(CatalogReader::class, EloquentCatalogReader::class);
    }
}
