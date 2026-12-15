<?php

declare(strict_types=1);

namespace App\Modules\Entitlements;

use App\Modules\Clients\Events\ClientErased;
use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Clients\Support\ClientPanels;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Journal\EntitlementErasureCheck;
use App\Modules\Entitlements\Journal\EntitlementJournal;
use App\Modules\Entitlements\Journal\EntryJournal;
use App\Modules\Entitlements\Listeners\ForgetPauseReasonsOnErase;
use App\Modules\Entitlements\Listeners\MoveEntitlementsOnMerge;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Livewire\HomeEntries;
use App\Modules\Entitlements\Livewire\HomeRenewals;
use App\Modules\Entitlements\Livewire\Renewals;
use App\Modules\Entitlements\Queries\AccessChecks;
use App\Modules\Entitlements\Queries\EntitlementClientSegments;
use App\Modules\Entitlements\Queries\EntitlementClientStatuses;
use App\Modules\Entitlements\Queries\EntitlementFigures;
use App\Modules\Entitlements\Queries\EntitlementOfferHolders;
use App\Modules\Entitlements\Queries\EntitlementTodos;
use App\Modules\Entitlements\Support\EntitlementDesk;
use App\Modules\Entitlements\Support\EntitlementEntries;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\ClientErasure;
use App\Support\Clients\ClientJournal;
use App\Support\Clients\ClientSegments;
use App\Support\Clients\ClientStatuses;
use App\Support\Commands\CommandAction;
use App\Support\Commands\CommandRegistry;
use App\Support\Home\HomeColumn;
use App\Support\Home\HomeKind;
use App\Support\Home\HomePanel;
use App\Support\Home\HomeRegistry;
use App\Support\Offers\OfferHolders;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class EntitlementsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Entitlements::class, EntitlementDesk::class);
        // Statut d'accès des clients, lu par les écrans qui montrent des clients (barre de commande…).
        $this->app->bind(ClientAccess::class, AccessChecks::class);
        $this->app->bind(ClientStatuses::class, EntitlementClientStatuses::class);
        $this->app->bind(ClientSegments::class, EntitlementClientSegments::class);
        $this->app->bind(OfferHolders::class, EntitlementOfferHolders::class);
        // Les entrées en salle (scan, « Entrée ») et les séances des carnets.
        $this->app->bind(ClientEntries::class, EntitlementEntries::class);
    }

    public function boot(SettingsRegistry $registry, ClientPanels $panels, ClientJournal $journal, ClientErasure $erasure, HomeRegistry $home, CommandRegistry $commands): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'entitlements');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'entitlements');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'entitlements.client', class: ClientEntitlements::class);
        $panels->add('entitlements.client', 'entitlements.view');
        $journal->add('rights', EntitlementJournal::class, 'entitlements.view', 'calendar-clock');
        // Les venues ont leur filtre ; dans « Tout », elles cacheraient les notes et les achats.
        $journal->add('visits', EntryJournal::class, 'entitlements.view', 'log-in', inAll: false);

        Livewire::addComponent(name: 'entitlements.home-renewals', class: HomeRenewals::class);
        Livewire::addComponent(name: 'entitlements.renewals', class: Renewals::class);
        Livewire::addComponent(name: 'entitlements.home-entries', class: HomeEntries::class);
        $home->panel(new HomePanel('entitlements.entries', 'entitlements.home-entries', [HomeKind::Desk], HomeColumn::Side, 20, ['entitlements.enter']));
        $home->panel(new HomePanel('entitlements.renewals', 'entitlements.home-renewals', [HomeKind::Desk, HomeKind::Manager], HomeColumn::Side, 30, ['entitlements.view']));
        $home->figures(EntitlementFigures::class);
        $home->todos(EntitlementTodos::class);
        $commands->action(new CommandAction(
            'entitlements.renewals', 'entitlements::entitlements.command.renewals', 'entitlements.renewals', 'calendar-clock',
            abilities: ['entitlements.view'], keywords: 'entitlements::entitlements.command.keywords', order: 30, suggested: true,
        ));

        // Règles de pause, propres à chaque succursale si besoin.
        $registry->declare(new SettingDefinition('entitlements.pause_min_days', SettingType::Integer, 7, SettingScope::Branch, 1, 365));
        $registry->declare(new SettingDefinition('entitlements.pause_max_days', SettingType::Integer, 30, SettingScope::Branch, 0, 365));
        // Préventes : un début choisi jusqu'à tant de jours ; au-delà, seul « à la suite » est possible.
        $registry->declare(new SettingDefinition('entitlements.presale_max_days', SettingType::Integer, 30, SettingScope::Branch, 1, 365));

        Event::listen(ClientsMerged::class, MoveEntitlementsOnMerge::class);
        // Effacement d'un client : refusé tant qu'un abonnement court ; ses motifs de pause partent.
        $erasure->add(EntitlementErasureCheck::class);
        Event::listen(ClientErased::class, ForgetPauseReasonsOnErase::class);
    }
}
