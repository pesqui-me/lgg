<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Events\OfferPriceChanged;
use App\Modules\Catalog\Listeners\LockCodeOnFirstSale;
use App\Modules\Catalog\Livewire\OfferList;
use App\Modules\Catalog\Livewire\OfferPage;
use App\Modules\Catalog\Livewire\OfferShowcase;
use App\Modules\Catalog\Livewire\OfferWizard;
use App\Modules\Catalog\Livewire\PromotionEditor;
use App\Modules\Catalog\Livewire\PromotionList;
use App\Modules\Catalog\Livewire\RegistrationFeeSettings;
use App\Modules\Catalog\Queries\OfferDirectory;
use App\Modules\Catalog\Queries\RegistrationFees;
use App\Modules\Entitlements\Events\EntitlementGranted;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use App\Support\Offers\OfferSales;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Offers::class, OfferDirectory::class);
        $this->app->singleton(OfferSales::class);
    }

    public function boot(NotificationCatalog $catalog, Navigation $navigation, SettingsRegistry $registry): void
    {
        $navigation->add(new NavItem('catalog', 'catalog::catalog.nav', 'catalog.offers', 'tag', ['catalog.manage_offers', 'catalog.view'], order: 40, activeRoutes: 'catalog.*'));
        $navigation->add(new NavItem('catalog-fee', 'catalog::catalog.fee.nav', 'settings.registration-fee', 'receipt', ['catalog.manage_offers'], NavSection::Settings, 27, description: 'catalog::catalog.fee.nav_description'));

        $registry->declare(
            // Frais d'inscription d'un nouveau client : désactivés au départ, un montant par succursale.
            new SettingDefinition(RegistrationFees::ON, SettingType::Boolean, false, SettingScope::Branch),
            new SettingDefinition(RegistrationFees::AMOUNT, SettingType::Integer, 0, SettingScope::Branch, 0, RegistrationFees::MAX),
        );

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'catalog');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'catalog');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'catalog.offer-list', class: OfferList::class);
        Livewire::addComponent(name: 'catalog.offer-wizard', class: OfferWizard::class);
        Livewire::addComponent(name: 'catalog.offer-page', class: OfferPage::class);
        Livewire::addComponent(name: 'catalog.offer-showcase', class: OfferShowcase::class);
        Livewire::addComponent(name: 'catalog.promotion-editor', class: PromotionEditor::class);
        Livewire::addComponent(name: 'catalog.promotion-list', class: PromotionList::class);
        Livewire::addComponent(name: 'catalog.registration-fee', class: RegistrationFeeSettings::class);

        // Première vente d'une offre : son code est figé.
        Event::listen(EntitlementGranted::class, LockCodeOnFirstSale::class);

        $catalog->declare(
            new EventDefinition('catalog.price_changed', OfferPriceChanged::class, 'catalog', ['code', 'name', 'price', 'previous'], defaultRules: [
                // La direction voit chaque changement de tarif, quelle que soit la succursale.
                new Rule(
                    'catalog.price_changed.direction',
                    'catalog.price_changed',
                    [Recipient::role('owner'), Recipient::role('director')],
                    [Channel::InApp],
                    allBranches: true,
                ),
            ]),
        );
    }
}
