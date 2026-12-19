<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\Clients\Events\ClientErased;
use App\Modules\Entitlements\Events\EntitlementGranted;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Site\Console\AlertLapsedReservationsCommand;
use App\Modules\Site\Contracts\Showcase;
use App\Modules\Site\Events\ReservationLapsed;
use App\Modules\Site\Events\ReservationPlaced;
use App\Modules\Site\Http\SetSiteLocale;
use App\Modules\Site\Http\SiteLayout;
use App\Modules\Site\Listeners\CloseReservationOnGrant;
use App\Modules\Site\Listeners\ForgetOrdersOnErase;
use App\Modules\Site\Listeners\MarkOrderPaidOnPayment;
use App\Modules\Site\Livewire\ClubPagesStudio;
use App\Modules\Site\Livewire\ImageStudio;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Livewire\Studio;
use App\Modules\Site\Models\SiteOrder;
use App\Modules\Site\Queries\ClubPages;
use App\Modules\Site\Queries\Reservations;
use App\Modules\Site\Queries\ShowcaseQuery;
use App\Modules\Site\Queries\SiteButtons;
use App\Modules\Site\Queries\SiteImages;
use App\Modules\Site\Queries\SiteOfferSales;
use App\Modules\Site\Queries\SiteRenewals;
use App\Modules\Site\Queries\SiteTexts;
use App\Modules\Site\Queries\SiteTodos;
use App\Support\Home\HomeRegistry;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\Importance;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use App\Support\Offers\OfferSales;
use App\Support\Offers\OnlineRenewals;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class SiteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SiteTexts::class);
        $this->app->scoped(SiteImages::class);
        $this->app->scoped(ClubPages::class);
        $this->app->bind(Showcase::class, ShowcaseQuery::class);
        // Le client renouvelle son abonnement depuis le lien de sa carte (module des droits d'accès).
        $this->app->bind(OnlineRenewals::class, SiteRenewals::class);
    }

    public function boot(Navigation $navigation, HomeRegistry $home, OfferSales $offerSales, SettingsRegistry $registry, NotificationCatalog $catalog): void
    {
        $registry->declare(
            // Le bouton principal du site : essayer une séance (découverte ou séance) ou voir les abonnements.
            new SettingDefinition(SiteButtons::MAIN_ACTION, SettingType::String, 'trial'),
            // Le WhatsApp du club, au format international ; vide : pas de bouton pour ce club.
            new SettingDefinition(SiteButtons::WHATSAPP, SettingType::String, '', SettingScope::Branch),
            // Réserver en ligne, payer à l'accueil : heures pendant lesquelles la réservation tient.
            new SettingDefinition(Reservations::HOURS, SettingType::Integer, 48, SettingScope::Branch, Reservations::HOURS_MIN, Reservations::HOURS_MAX),
        );
        $catalog->declare(
            new EventDefinition(ReservationPlaced::KEY, ReservationPlaced::class, 'site', ['branch', 'client', 'offer', 'code', 'until'], defaultRules: [
                new Rule(ReservationPlaced::KEY.'.desk', ReservationPlaced::KEY, [Recipient::role('reception'), Recipient::role('manager')], [Channel::InApp], Importance::Info),
            ]),
            new EventDefinition(ReservationLapsed::KEY, ReservationLapsed::class, 'site', ['branch', 'client', 'offer', 'code', 'until'], defaultRules: [
                new Rule(ReservationLapsed::KEY.'.manager', ReservationLapsed::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Info),
            ]),
        );
        if ($this->app->runningInConsole()) {
            $this->commands([AlertLapsedReservationsCommand::class]);
        }

        $offerSales->add(SiteOfferSales::class);
        $home->todos(SiteTodos::class);

        $navigation->add(
            new NavItem('site-orders', 'site::site.orders.nav', 'site.orders', 'shopping-cart', ['site.view_orders'], order: 25,
                // Ventes payées en ligne dont le client n'a pas encore été reçu.
                badge: fn (): int => SiteOrder::query()->whereNotNull('paid_at')->whereNull('handled_at')->count(),
                // Gérant et direction ont « Trésorerie » à la place (menu de 7 entrées) : les commandes
                // restent dans « À faire » de l'accueil et à leur adresse.
                hiddenFor: ['finance.view']),
            new NavItem('site-studio', 'site::site.studio.nav', 'site.studio', 'panels-top-left', ['site.manage'], NavSection::Settings, 20, description: 'site::site.studio.nav_description'),
        );

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'site');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'site');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        // Le WhatsApp des clubs, sur chaque page du site.
        View::composer('site::layout', SiteLayout::class);

        Livewire::addComponent(name: 'site.purchase', class: Purchase::class);
        Livewire::addComponent(name: 'site.studio', class: Studio::class);
        Livewire::addComponent(name: 'site.orders', class: OrderList::class);
        Livewire::addComponent(name: 'site.images', class: ImageStudio::class);
        Livewire::addComponent(name: 'site.clubs', class: ClubPagesStudio::class);
        // La langue choisie sur le site suit le client dans les requêtes Livewire.
        Livewire::addPersistentMiddleware([SetSiteLocale::class]);

        Event::listen(PaymentSucceeded::class, MarkOrderPaidOnPayment::class);
        // Un client efface ses données : ses coordonnées partent aussi de ses commandes en ligne.
        Event::listen(ClientErased::class, ForgetOrdersOnErase::class);
        // Une réservation payée à la caisse est reçue quand le droit d'accès de l'offre s'ouvre.
        Event::listen(EntitlementGranted::class, CloseReservationOnGrant::class);
    }
}
