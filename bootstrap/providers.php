<?php

declare(strict_types=1);

use App\Modules\Access\AccessServiceProvider;
use App\Modules\Catalog\CatalogServiceProvider;
use App\Modules\Clients\ClientsServiceProvider;
use App\Modules\Entitlements\EntitlementsServiceProvider;
use App\Modules\Finance\FinanceServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Inventory\InventoryServiceProvider;
use App\Modules\Licensing\LicensingServiceProvider;
use App\Modules\Notifications\NotificationsServiceProvider;
use App\Modules\Organization\OrganizationServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Sales\SalesServiceProvider;
use App\Modules\Shell\ShellServiceProvider;
use App\Modules\Site\SiteServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    LicensingServiceProvider::class,
    OrganizationServiceProvider::class,
    IdentityServiceProvider::class,
    NotificationsServiceProvider::class,
    CatalogServiceProvider::class,
    ClientsServiceProvider::class,
    EntitlementsServiceProvider::class,
    SalesServiceProvider::class,
    InventoryServiceProvider::class,
    AccessServiceProvider::class,
    FinanceServiceProvider::class,
    PaymentsServiceProvider::class,
    SiteServiceProvider::class,
    ShellServiceProvider::class,
];
