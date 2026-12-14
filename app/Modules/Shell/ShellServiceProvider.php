<?php

declare(strict_types=1);

namespace App\Modules\Shell;

use App\Modules\Shell\Livewire\CommandBar;
use App\Modules\Shell\Livewire\Home;
use App\Modules\Shell\Livewire\HomeBranches;
use App\Modules\Shell\Livewire\HomeDay;
use App\Modules\Shell\Livewire\HomePoint;
use App\Modules\Shell\Livewire\HomeTodo;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Home\HomeColumn;
use App\Support\Home\HomeKind;
use App\Support\Home\HomePanel;
use App\Support\Home\HomeRegistry;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Coquille de l'espace de gestion : accueils par métier, menu par rôle et page des réglages.
 */
final class ShellServiceProvider extends ServiceProvider
{
    public function boot(Navigation $navigation, HomeRegistry $home): void
    {
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'shell');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'shell');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $navigation->add(new NavItem('home', 'shell::shell.nav.home', 'admin.home', 'house', order: 0));

        Livewire::addComponent(name: 'shell.command-bar', class: CommandBar::class);
        Livewire::addComponent(name: 'shell.scan', class: Scan::class);
        Livewire::addComponent(name: 'shell.home', class: Home::class);
        Livewire::addComponent(name: 'shell.home-todo', class: HomeTodo::class);
        Livewire::addComponent(name: 'shell.home-day', class: HomeDay::class);
        Livewire::addComponent(name: 'shell.home-point', class: HomePoint::class);
        Livewire::addComponent(name: 'shell.home-branches', class: HomeBranches::class);

        $home->panel(
            // Comptoir : ce qui attend l'accueil, en premier.
            new HomePanel('shell.todo', 'shell.home-todo', [HomeKind::Desk], HomeColumn::Main, 10),
            // Gérant : la journée du club, ce qui reste à faire, le point du jour à partager.
            new HomePanel('shell.day', 'shell.home-day', [HomeKind::Manager], HomeColumn::Main, 10),
            new HomePanel('shell.todo-side', 'shell.home-todo', [HomeKind::Manager], HomeColumn::Side, 20),
            new HomePanel('shell.point', 'shell.home-point', [HomeKind::Manager], HomeColumn::Side, 40),
            // Admins : toutes les succursales, une carte par club.
            new HomePanel('shell.branches', 'shell.home-branches', [HomeKind::Owner], HomeColumn::Main, 10),
        );
    }
}
