<?php

declare(strict_types=1);

use App\Modules\AuditSecurity\Providers\AuditSecurityServiceProvider;
use App\Modules\Establishments\Providers\EstablishmentsServiceProvider;
use App\Modules\IdentityAccess\Providers\IdentityAccessServiceProvider;
use App\Modules\Tenancy\Providers\TenancyServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    EstablishmentsServiceProvider::class,
    IdentityAccessServiceProvider::class,
    AuditSecurityServiceProvider::class,
];
