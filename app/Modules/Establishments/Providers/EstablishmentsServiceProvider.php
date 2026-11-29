<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Providers;

use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Establishments\Services\EloquentEstablishmentDirectory;
use Illuminate\Support\ServiceProvider;

final class EstablishmentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // « scoped » : la mémoïsation ne survit pas à la requête.
        $this->app->scoped(EstablishmentDirectory::class, EloquentEstablishmentDirectory::class);
    }
}
