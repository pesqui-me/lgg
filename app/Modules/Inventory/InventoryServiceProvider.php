<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Inventory\Events\StockRanLow;
use App\Modules\Inventory\Events\StockWentNegative;
use App\Modules\Inventory\Livewire\StockPage;
use App\Modules\Inventory\Queries\InventoryStock;
use App\Modules\Inventory\Queries\StockLevels;
use App\Support\Branches\BranchContext;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\Importance;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Produits et stock (module 4, Caisse) : le catalogue des produits tenu par la direction, le
 * stock de chaque salle (réceptions, inventaires) et les alertes au gérant.
 */
final class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Stock::class, InventoryStock::class);
    }

    public function boot(Navigation $navigation, NotificationCatalog $catalog): void
    {
        $navigation->add(new NavItem('inventory', 'inventory::inventory.nav', 'inventory.index', 'package', ['inventory.view'], order: 30, activeRoutes: 'inventory.*',
            // Produits à commander ou à vérifier dans la salle du gérant.
            badge: function (): ?int {
                $branchId = app(BranchContext::class)->id();

                return $branchId === null ? null : app(StockLevels::class)->alertCount($branchId);
            }));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'inventory');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'inventory');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'inventory.stock', class: StockPage::class);

        $catalog->declare(
            new EventDefinition(StockRanLow::KEY, StockRanLow::class, 'inventory', ['branch', 'product', 'stock', 'threshold'], ['stock'], defaultRules: [
                new Rule(StockRanLow::KEY.'.manager', StockRanLow::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Action),
            ]),
            new EventDefinition(StockWentNegative::KEY, StockWentNegative::class, 'inventory', ['branch', 'product', 'stock'], ['stock'], defaultRules: [
                new Rule(StockWentNegative::KEY.'.manager', StockWentNegative::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Action),
            ]),
        );
    }
}
