<?php

declare(strict_types=1);

use App\Modules\Licensing\LicensingServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    LicensingServiceProvider::class,
];
