<?php

declare(strict_types=1);

namespace App\Modules\Licensing;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class LicensingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/licensing.php', 'licensing');

        $this->app->singleton(Licence::class, function (Application $app): Licence {
            /** @var Repository $config */
            $config = $app->make('config');

            return new Licence(
                new LicenceVerifier((string) $config->get('licensing.public_key', '')),
                $config->get('licensing.key') !== null ? (string) $config->get('licensing.key') : null,
                (string) $config->get('licensing.installation_id', ''),
                (int) $config->get('licensing.grace_days', 15),
            );
        });
    }
}
