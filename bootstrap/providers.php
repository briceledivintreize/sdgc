<?php

declare(strict_types=1);

use App\Modules\AuditSecurity\Providers\AuditSecurityServiceProvider;
use App\Modules\Billing\Providers\BillingServiceProvider;
use App\Modules\CashRegister\Providers\CashRegisterServiceProvider;
use App\Modules\Catalog\Providers\CatalogServiceProvider;
use App\Modules\Establishments\Providers\EstablishmentsServiceProvider;
use App\Modules\FloorManagement\Providers\FloorManagementServiceProvider;
use App\Modules\IdentityAccess\Providers\IdentityAccessServiceProvider;
use App\Modules\Inventory\Providers\InventoryServiceProvider;
use App\Modules\KitchenBar\Providers\KitchenBarServiceProvider;
use App\Modules\Messaging\Providers\MessagingServiceProvider;
use App\Modules\Operations\Providers\OperationsServiceProvider;
use App\Modules\Ordering\Providers\OrderingServiceProvider;
use App\Modules\PricingTaxes\Providers\PricingTaxesServiceProvider;
use App\Modules\QrAccess\Providers\QrAccessServiceProvider;
use App\Modules\Tenancy\Providers\TenancyServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    EstablishmentsServiceProvider::class,
    IdentityAccessServiceProvider::class,
    AuditSecurityServiceProvider::class,
    FloorManagementServiceProvider::class,
    QrAccessServiceProvider::class,
    PricingTaxesServiceProvider::class,
    CatalogServiceProvider::class,
    OrderingServiceProvider::class,
    KitchenBarServiceProvider::class,
    MessagingServiceProvider::class,
    BillingServiceProvider::class,
    CashRegisterServiceProvider::class,
    InventoryServiceProvider::class,
    OperationsServiceProvider::class,
];
