<?php

declare(strict_types=1);

namespace App\Modules\Shell;

use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use Illuminate\Support\ServiceProvider;

/**
 * Coquille de l'espace de gestion : accueil, menu par rôle et page des réglages.
 */
final class ShellServiceProvider extends ServiceProvider
{
    public function boot(Navigation $navigation): void
    {
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'shell');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'shell');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $navigation->add(new NavItem('home', 'shell::shell.nav.home', 'admin.home', 'house', order: 0));
    }
}
