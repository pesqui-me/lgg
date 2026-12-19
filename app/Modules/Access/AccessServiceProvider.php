<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Modules\Access\Events\CardLent;
use App\Modules\Access\Events\ClientLetIn;
use App\Modules\Access\Events\OfflineChecks;
use App\Modules\Access\Events\RoomAlmostFull;
use App\Modules\Access\Listeners\CancelPassageOnUndo;
use App\Modules\Access\Listeners\MovePassagesOnMerge;
use App\Modules\Access\Listeners\RecordPassageOnEntry;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\HomeInside;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\Guests;
use App\Modules\Access\Queries\PublicRoomsQuery;
use App\Modules\Access\Support\AccessPassages;
use App\Modules\Access\Support\AccessTodos;
use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Entitlements\Events\ClientEntered;
use App\Modules\Entitlements\Events\EntryUndone;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Support\Access\GuestVisits;
use App\Support\Access\Passages;
use App\Support\Access\PublicRooms;
use App\Support\Home\HomeColumn;
use App\Support\Home\HomeKind;
use App\Support\Home\HomePanel;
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
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Accès (module 6) : le journal des passages (entrées, sorties, refus, cartes inconnues), qui est
 * en salle en ce moment, et les règles d'accès de chaque salle.
 */
final class AccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Passages::class, AccessPassages::class);
        $this->app->bind(GuestVisits::class, Guests::class);
        // Horaires, « ouvert maintenant » et affluence sans chiffres, pour le site public.
        $this->app->bind(PublicRooms::class, PublicRoomsQuery::class);
    }

    public function boot(Navigation $navigation, SettingsRegistry $registry, HomeRegistry $home, NotificationCatalog $catalog): void
    {
        $home->panel(new HomePanel('access.inside', 'access.home-inside', [HomeKind::Desk, HomeKind::Manager], HomeColumn::Side, 15, ['access.view']));
        // Gérant et direction (menu de 7 entrées) : « En salle » est sur leur accueil, avec le lien.
        $navigation->add(new NavItem('access', 'access::access.nav', 'access.index', 'users', ['access.view'], order: 12, activeRoutes: 'access.*', hiddenFor: ['finance.view']));
        $navigation->add(new NavItem('access-settings', 'access::access.settings.nav', 'settings.access', 'scan-line', ['access.configure'], NavSection::Settings, 32, description: 'access::access.settings.nav_description'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'access');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'access');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'access.room', class: RoomPage::class);
        Livewire::addComponent(name: 'access.settings', class: AccessSettings::class);
        Livewire::addComponent(name: 'access.home-inside', class: HomeInside::class);

        $registry->declare(
            // Le 2e passage de la carte note la sortie : allumé par défaut (réponse du 18 déc.).
            new SettingDefinition(AccessRules::EXIT_ON_RESCAN, SettingType::Boolean, true, SettingScope::Branch),
            new SettingDefinition(AccessRules::STAY_MINUTES, SettingType::Integer, AccessRules::DEFAULT_STAY, SettingScope::Branch, AccessRules::STAY_MIN, AccessRules::STAY_MAX),
            // Laisser entrer quand même : permis, une fois par client et par mois sans le code du gérant.
            new SettingDefinition(AccessRules::LET_IN, SettingType::Boolean, true, SettingScope::Branch),
            new SettingDefinition(AccessRules::LET_IN_FREE, SettingType::Integer, AccessRules::DEFAULT_LET_IN_FREE, SettingScope::Branch, 0, AccessRules::LET_IN_FREE_MAX),
            // QR de la carte sur téléphone vérifié au scan, et « carte prêtée ? » à 30 minutes.
            new SettingDefinition(AccessRules::LIVE_QR, SettingType::Boolean, true, SettingScope::Branch),
            new SettingDefinition(AccessRules::LENT_MINUTES, SettingType::Integer, AccessRules::DEFAULT_LENT, SettingScope::Branch, 0, AccessRules::LENT_MAX),
            // Le poste d'accueil continue sans internet avec la liste du jour.
            new SettingDefinition(AccessRules::OFFLINE_DESK, SettingType::Boolean, true, SettingScope::Branch),
            // Places dans la salle : l'affluence se lit « 23 sur 60 », le gérant est prévenu à 90 %.
            new SettingDefinition(AccessRules::CAPACITY, SettingType::Integer, 0, SettingScope::Branch, 0, AccessRules::CAPACITY_MAX),
        );

        $catalog->declare(
            new EventDefinition(ClientLetIn::KEY, ClientLetIn::class, 'access', ['branch', 'client', 'why', 'motive', 'by'], defaultRules: [
                new Rule(ClientLetIn::KEY.'.manager', ClientLetIn::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Info),
            ]),
            new EventDefinition(CardLent::KEY, CardLent::class, 'access', ['branch', 'client', 'other', 'minutes'], defaultRules: [
                new Rule(CardLent::KEY.'.manager', CardLent::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Info),
            ]),
            new EventDefinition(RoomAlmostFull::KEY, RoomAlmostFull::class, 'access', ['branch', 'inside', 'capacity'], defaultRules: [
                new Rule(RoomAlmostFull::KEY.'.manager', RoomAlmostFull::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Info),
            ]),
            new EventDefinition(OfflineChecks::KEY, OfflineChecks::class, 'access', ['branch', 'count', 'clients'], defaultRules: [
                new Rule(OfflineChecks::KEY.'.manager', OfflineChecks::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Info),
            ]),
        );
        $home->todos(AccessTodos::class);

        Event::listen(ClientEntered::class, RecordPassageOnEntry::class);
        Event::listen(EntryUndone::class, CancelPassageOnUndo::class);
        Event::listen(ClientsMerged::class, MovePassagesOnMerge::class);
    }
}
