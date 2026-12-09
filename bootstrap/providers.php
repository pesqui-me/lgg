<?php

declare(strict_types=1);

use App\Modules\Licensing\LicensingServiceProvider;
use App\Modules\Organization\OrganizationServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    LicensingServiceProvider::class,
    OrganizationServiceProvider::class,
];
