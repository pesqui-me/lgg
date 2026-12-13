<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Queries\ClientDirectory;
use App\Modules\Clients\Queries\ClientFigures;
use App\Modules\Clients\Support\ClientPanels;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Support\Home\HomeRegistry;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class ClientsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Clients::class, ClientDirectory::class);
        $this->app->singleton(ClientPanels::class);
    }

    public function boot(SettingsRegistry $registry, Navigation $navigation, HomeRegistry $home): void
    {
        $navigation->add(new NavItem('clients', 'clients::clients.nav', 'clients.index', 'users', ['clients.view'], order: 10, activeRoutes: 'clients.*'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'clients');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'clients');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'clients.list', class: ClientList::class);
        Livewire::addComponent(name: 'clients.form', class: ClientForm::class);
        $home->figures(ClientFigures::class);

        // Préfixe des codes clients (ex. « LG » → LG000123). Vide par défaut.
        $registry->declare(new SettingDefinition('clients.code_prefix', SettingType::String, ''));
    }
}
