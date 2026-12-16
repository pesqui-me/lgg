<?php

declare(strict_types=1);

namespace App\Modules\Finance;

use App\Modules\Finance\Listeners\RecordOnlinePayment;
use App\Modules\Finance\Listeners\RecordSalePayment;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Livewire\TreasuryPage;
use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Sales\Events\SalePaymentTaken;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Trésorerie (module 5, cœur) : les comptes où se trouve l'argent, le registre en ajout seul, et les
 * encaissements de la caisse et du site rangés automatiquement sur le bon compte.
 */
final class FinanceServiceProvider extends ServiceProvider
{
    public function boot(Navigation $navigation): void
    {
        $navigation->add(new NavItem('finance', 'finance::finance.nav', 'finance.index', 'vault', ['finance.view'], order: 35, activeRoutes: 'finance.*'));
        $navigation->add(new NavItem('finance-settings', 'finance::finance.settings.nav', 'settings.finance', 'vault', ['finance.configure'], NavSection::Settings, 33, description: 'finance::finance.settings.nav_description'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'finance');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'finance');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'finance.treasury', class: TreasuryPage::class);
        Livewire::addComponent(name: 'finance.settings', class: FinanceSettings::class);

        Event::listen(SalePaymentTaken::class, RecordSalePayment::class);
        Event::listen(PaymentSucceeded::class, RecordOnlinePayment::class);
    }
}
