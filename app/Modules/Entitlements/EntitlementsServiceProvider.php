<?php

declare(strict_types=1);

namespace App\Modules\Entitlements;

use App\Modules\Clients\Events\ClientErased;
use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Clients\Support\ClientPanels;
use App\Modules\Clients\Support\MemberPagePanels;
use App\Modules\Entitlements\Console\SendRemindersCommand;
use App\Modules\Entitlements\Console\SendWeeklyReportsCommand;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Entitlements\Events\AccessBlocked;
use App\Modules\Entitlements\Events\BlockedAtDesk;
use App\Modules\Entitlements\Events\BranchClosed;
use App\Modules\Entitlements\Events\DaysGifted;
use App\Modules\Entitlements\Events\EntitlementTransferred;
use App\Modules\Entitlements\Events\GiftRequestAnswered;
use App\Modules\Entitlements\Events\GiftRequested;
use App\Modules\Entitlements\Events\PauseRequested;
use App\Modules\Entitlements\Events\RemindersReached;
use App\Modules\Entitlements\Events\WeeklyReportReady;
use App\Modules\Entitlements\Journal\EntitlementErasureCheck;
use App\Modules\Entitlements\Journal\EntitlementJournal;
use App\Modules\Entitlements\Journal\EntryJournal;
use App\Modules\Entitlements\Listeners\ForgetPauseReasonsOnErase;
use App\Modules\Entitlements\Listeners\MoveEntitlementsOnMerge;
use App\Modules\Entitlements\Livewire\BranchClosures;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Livewire\ClientGiftRequests;
use App\Modules\Entitlements\Livewire\ClientPauseRequests;
use App\Modules\Entitlements\Livewire\ClientTransfer;
use App\Modules\Entitlements\Livewire\EntitlementImportPage;
use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Livewire\HomeEntries;
use App\Modules\Entitlements\Livewire\HomeRenewals;
use App\Modules\Entitlements\Livewire\MemberSubscription;
use App\Modules\Entitlements\Livewire\MemberVisits;
use App\Modules\Entitlements\Livewire\Renewals;
use App\Modules\Entitlements\Livewire\WeeklyReport;
use App\Modules\Entitlements\Queries\AccessChecks;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\EntitlementClientSegments;
use App\Modules\Entitlements\Queries\EntitlementClientStatuses;
use App\Modules\Entitlements\Queries\EntitlementFigures;
use App\Modules\Entitlements\Queries\EntitlementOfferHolders;
use App\Modules\Entitlements\Queries\EntitlementTodos;
use App\Modules\Entitlements\Support\EntitlementAccessAlerts;
use App\Modules\Entitlements\Support\EntitlementDesk;
use App\Modules\Entitlements\Support\EntitlementEntries;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Support\Clients\AccessAlerts;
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
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\Importance;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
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
        $this->app->bind(AccessAlerts::class, EntitlementAccessAlerts::class);
    }

    public function boot(SettingsRegistry $registry, ClientPanels $panels, ClientJournal $journal, ClientErasure $erasure, HomeRegistry $home, CommandRegistry $commands, Navigation $navigation, NotificationCatalog $catalog, MemberPagePanels $member): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'entitlements');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'entitlements');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        // Une pause demandée depuis le téléphone s'affiche en tête de la fiche, à accepter ou refuser.
        Livewire::addComponent(name: 'entitlements.client-requests', class: ClientPauseRequests::class);
        $panels->add('entitlements.client-requests', 'entitlements.view');
        // Les jours offerts demandés à la direction, en tête de fiche, à accorder ou à refuser.
        Livewire::addComponent(name: 'entitlements.client-gifts', class: ClientGiftRequests::class);
        $panels->add('entitlements.client-gifts', 'entitlements.gift');
        Livewire::addComponent(name: 'entitlements.client', class: ClientEntitlements::class);
        $panels->add('entitlements.client', 'entitlements.view');
        // Transférer un abonnement (à une autre personne ou dans une autre salle) : la direction.
        Livewire::addComponent(name: 'entitlements.client-transfer', class: ClientTransfer::class);

        // « Mon abonnement » sur la carte du client (son téléphone, sans compte).
        Livewire::addComponent(name: 'entitlements.member', class: MemberSubscription::class);
        $member->add('entitlements.member', MemberPagePanels::TOP);
        Livewire::addComponent(name: 'entitlements.member-visits', class: MemberVisits::class);
        $member->add('entitlements.member-visits', MemberPagePanels::BOTTOM);
        $catalog->declare(
            new EventDefinition('entitlements.pause_requested', PauseRequested::class, 'entitlements', ['client', 'offer', 'from', 'days'], ['days'], defaultRules: [
                new Rule(
                    'entitlements.pause_requested.desk',
                    'entitlements.pause_requested',
                    [Recipient::role('reception'), Recipient::role('manager')],
                    [Channel::InApp],
                    Importance::Action,
                ),
            ]),
            // Les gestes de l'équipe : la direction voit les jours offerts par le gérant, et décide
            // de ceux qu'il demande au-delà de sa limite ; le gérant connaît la réponse.
            new EventDefinition(DaysGifted::KEY, DaysGifted::class, 'entitlements', ['client', 'offer', 'days', 'reason', 'by'], ['days'], defaultRules: [
                new Rule('entitlements.days_gifted.direction', DaysGifted::KEY, [Recipient::role('owner'), Recipient::role('director')], [Channel::InApp]),
            ]),
            new EventDefinition(GiftRequested::KEY, GiftRequested::class, 'entitlements', ['client', 'offer', 'days', 'reason', 'by'], ['days'], defaultRules: [
                new Rule('entitlements.gift_requested.direction', GiftRequested::KEY, [Recipient::role('owner'), Recipient::role('director')], [Channel::InApp], Importance::Action),
            ]),
            new EventDefinition(GiftRequestAnswered::ACCEPTED, GiftRequestAnswered::class, 'entitlements', ['client', 'offer', 'days'], ['days'], defaultRules: [
                new Rule('entitlements.gift_accepted.subject', GiftRequestAnswered::ACCEPTED, [Recipient::subject()], [Channel::InApp]),
            ]),
            new EventDefinition(GiftRequestAnswered::REFUSED, GiftRequestAnswered::class, 'entitlements', ['client', 'offer', 'days'], ['days'], defaultRules: [
                new Rule('entitlements.gift_refused.subject', GiftRequestAnswered::REFUSED, [Recipient::subject()], [Channel::InApp]),
            ]),
            // Accès bloqué : la direction le sait ; un client bloqué à l'accueil, le gérant arrive.
            new EventDefinition(AccessBlocked::KEY, AccessBlocked::class, 'entitlements', ['client', 'reason', 'by'], [], defaultRules: [
                new Rule('entitlements.access_blocked.direction', AccessBlocked::KEY, [Recipient::role('owner'), Recipient::role('director')], [Channel::InApp]),
            ]),
            new EventDefinition(BlockedAtDesk::KEY, BlockedAtDesk::class, 'entitlements', ['client', 'reason', 'by'], [], defaultRules: [
                new Rule('entitlements.blocked_at_desk.manager', BlockedAtDesk::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Urgent),
            ]),
            // Fermeture exceptionnelle notée par la direction : l'accueil et le gérant répondent aux clients.
            new EventDefinition(BranchClosed::KEY, BranchClosed::class, 'entitlements', ['dates', 'reason', 'effect', 'by'], [], defaultRules: [
                new Rule('entitlements.branch_closed.team', BranchClosed::KEY, [Recipient::role('reception'), Recipient::role('manager')], [Channel::InApp]),
            ]),
            // Un abonnement transféré par la direction : la salle qui le reçoit accueille le client.
            new EventDefinition(EntitlementTransferred::KEY, EntitlementTransferred::class, 'entitlements', ['client', 'offer', 'what', 'origin', 'reason', 'by'], [], defaultRules: [
                new Rule('entitlements.transferred.team', EntitlementTransferred::KEY, [Recipient::role('reception'), Recipient::role('manager')], [Channel::InApp]),
            ]),
            // Le point du lundi : le gérant et la direction relisent la semaine de la succursale.
            new EventDefinition(WeeklyReportReady::KEY, WeeklyReportReady::class, 'entitlements', ['branch', 'week', 'summary'], ['due', 'lost'], defaultRules: [
                new Rule('entitlements.weekly_report.team', WeeklyReportReady::KEY, [Recipient::role('manager'), Recipient::role('owner'), Recipient::role('director')], [Channel::InApp]),
            ]),
            // Moments de relance (passage des rappels automatiques) : une liste par moment.
            ...array_map(fn (ReminderKind $kind): EventDefinition => new EventDefinition(
                $kind->eventKey(), RemindersReached::class, 'entitlements', ['count', 'clients'], ['count'], defaultRules: [
                    new Rule(
                        $kind->ruleCode(),
                        $kind->eventKey(),
                        [Recipient::role(in_array($kind, [ReminderKind::PauseEnds, ReminderKind::PassLow], true) ? 'reception' : 'manager')],
                        [Channel::InApp],
                        // La veille de la fin : le client seul, par défaut (le gérant l'a vu 7 jours avant).
                        active: $kind !== ReminderKind::EndsTomorrow,
                    ),
                ],
            ), ReminderKind::cases()),
        );
        $journal->add('rights', EntitlementJournal::class, 'entitlements.view', 'calendar-clock');
        // Les venues ont leur filtre ; dans « Tout », elles cacheraient les notes et les achats.
        $journal->add('visits', EntryJournal::class, 'entitlements.view', 'log-in', inAll: false);

        Livewire::addComponent(name: 'entitlements.home-renewals', class: HomeRenewals::class);
        Livewire::addComponent(name: 'entitlements.renewals', class: Renewals::class);
        Livewire::addComponent(name: 'entitlements.weekly', class: WeeklyReport::class);
        Livewire::addComponent(name: 'entitlements.home-entries', class: HomeEntries::class);
        $home->panel(new HomePanel('entitlements.entries', 'entitlements.home-entries', [HomeKind::Desk], HomeColumn::Side, 20, ['entitlements.enter']));
        $home->panel(new HomePanel('entitlements.renewals', 'entitlements.home-renewals', [HomeKind::Desk, HomeKind::Manager], HomeColumn::Side, 30, ['entitlements.view']));
        $home->figures(EntitlementFigures::class);
        $home->todos(EntitlementTodos::class);
        $commands->action(new CommandAction(
            'entitlements.renewals', 'entitlements::entitlements.command.renewals', 'entitlements.renewals', 'calendar-clock',
            abilities: ['entitlements.view'], keywords: 'entitlements::entitlements.command.keywords', order: 30, suggested: true,
        ));
        $commands->action(new CommandAction(
            'entitlements.weekly', 'entitlements::entitlements.command.weekly', 'entitlements.weekly', 'chart-column',
            abilities: ['entitlements.report'], keywords: 'entitlements::entitlements.command.weekly_keywords', order: 32,
        ));

        Livewire::addComponent(name: 'entitlements.rules', class: EntitlementRulesSettings::class);
        Livewire::addComponent(name: 'entitlements.closures', class: BranchClosures::class);
        // Reprendre les abonnements de l'ancien logiciel (Réglages, direction seule).
        Livewire::addComponent(name: 'entitlements.import', class: EntitlementImportPage::class);
        $navigation->add(new NavItem('entitlements-import', 'entitlements::entitlements.import.nav', 'settings.entitlements-import', 'file-spreadsheet', ['entitlements.import'], NavSection::Settings, 29, description: 'entitlements::entitlements.import.nav_description'));
        $navigation->add(new NavItem('entitlements-rules', 'entitlements::entitlements.rules.nav', 'settings.entitlements', 'calendar-clock', ['entitlements.manage_rules'], NavSection::Settings, 28, description: 'entitlements::entitlements.rules.nav_description'));

        // Règles des abonnements, par succursale (Réglages › Abonnements, direction seule).
        $registry->declare(new SettingDefinition(BranchRules::MIN, SettingType::Integer, 7, SettingScope::Branch, 1, BranchRules::LIMIT));
        $registry->declare(new SettingDefinition(BranchRules::MAX, SettingType::Integer, 30, SettingScope::Branch, 1, BranchRules::LIMIT));
        $registry->declare(new SettingDefinition(BranchRules::ONE_PER_MONTH, SettingType::Boolean, true, SettingScope::Branch));
        $registry->declare(new SettingDefinition(BranchRules::MEDICAL, SettingType::Boolean, true, SettingScope::Branch));
        $registry->declare(new SettingDefinition(BranchRules::MEDICAL_MAX, SettingType::Integer, 90, SettingScope::Branch, 1, BranchRules::LIMIT));
        $registry->declare(new SettingDefinition(BranchRules::PHONE_REQUESTS, SettingType::Boolean, true, SettingScope::Branch));
        // Renouvellement en ligne depuis le téléphone : il faut aussi le paiement en ligne.
        $registry->declare(new SettingDefinition(BranchRules::RENEW_ONLINE, SettingType::Boolean, true, SettingScope::Branch));
        // Préventes : un début choisi jusqu'à tant de jours ; au-delà, seul « à la suite » est possible.
        $registry->declare(new SettingDefinition(BranchRules::PRESALE, SettingType::Integer, 30, SettingScope::Branch, 1, BranchRules::LIMIT));
        // Jours qu'un gérant offre seul, par client et par mois ; au-delà, il demande à la direction.
        $registry->declare(new SettingDefinition(BranchRules::GIFT_MAX, SettingType::Integer, 7, SettingScope::Branch, 0, BranchRules::GIFT_LIMIT));
        // Rappels automatiques au client, par e-mail : chaque moment s'éteint à part.
        foreach (ReminderKind::cases() as $kind) {
            $registry->declare(new SettingDefinition($kind->setting(), SettingType::Boolean, true, SettingScope::Branch));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SendRemindersCommand::class, SendWeeklyReportsCommand::class]);
        }

        Event::listen(ClientsMerged::class, MoveEntitlementsOnMerge::class);
        // Effacement d'un client : refusé tant qu'un abonnement court ; ses motifs de pause partent.
        $erasure->add(EntitlementErasureCheck::class);
        Event::listen(ClientErased::class, ForgetPauseReasonsOnErase::class);
    }
}
