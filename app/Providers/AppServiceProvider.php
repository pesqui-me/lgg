<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Branches\BranchContext;
use App\Support\Commands\CommandRegistry;
use App\Support\Home\HomeRegistry;
use App\Support\Navigation\Navigation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Une succursale courante par requête (scoped : remise à zéro entre deux requêtes).
        $this->app->scoped(BranchContext::class);

        // Les modules y déclarent leurs entrées de menu au démarrage.
        $this->app->singleton(Navigation::class);

        // Et leurs blocs, chiffres et choses à faire pour les accueils.
        $this->app->singleton(HomeRegistry::class);

        // Et leurs gestes et recherches pour la barre de commande.
        $this->app->singleton(CommandRegistry::class);
    }

    public function boot(): void
    {
        // Dates immuables partout : une date ne change pas en passant d'une méthode à l'autre.
        Date::use(CarbonImmutable::class);

        // Hors production : chargement paresseux, attributs inconnus et affectations silencieuses refusés.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
