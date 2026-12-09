<?php

declare(strict_types=1);

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Dates immuables partout : une date ne change pas en passant d'une méthode à l'autre.
        Date::use(CarbonImmutable::class);

        // Hors production : chargement paresseux, attributs inconnus et affectations silencieuses refusés.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
