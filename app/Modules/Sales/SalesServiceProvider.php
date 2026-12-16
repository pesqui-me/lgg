<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Clients\Support\MemberPagePanels;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Modules\Sales\Console\RemindOpenCashSessionsCommand;
use App\Modules\Sales\Console\SendTabRemindersCommand;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\CashFloatDiffers;
use App\Modules\Sales\Events\CashGapLarge;
use App\Modules\Sales\Events\CashGapReported;
use App\Modules\Sales\Events\CashLeftOpen;
use App\Modules\Sales\Events\CashOutLarge;
use App\Modules\Sales\Events\CreditNoteIssued;
use App\Modules\Sales\Events\DiscountGranted;
use App\Modules\Sales\Events\SaleCancelled;
use App\Modules\Sales\Events\SaleRecorded;
use App\Modules\Sales\Events\SaleRefunded;
use App\Modules\Sales\Events\TabLimitReached;
use App\Modules\Sales\Events\TabPaid;
use App\Modules\Sales\Events\TabReminded;
use App\Modules\Sales\Journal\SalesAlerts;
use App\Modules\Sales\Journal\SalesErasureCheck;
use App\Modules\Sales\Journal\SalesJournal;
use App\Modules\Sales\Listeners\EmailReceiptOnSale;
use App\Modules\Sales\Listeners\EmailTabReceipt;
use App\Modules\Sales\Listeners\MoveSalesOnMerge;
use App\Modules\Sales\Livewire\HomeHourly;
use App\Modules\Sales\Livewire\HomeMyDay;
use App\Modules\Sales\Livewire\HomeRecent;
use App\Modules\Sales\Livewire\MemberReceipts;
use App\Modules\Sales\Livewire\MemberTab;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleList;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Livewire\TabBoard;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\CashRules;
use App\Modules\Sales\Queries\DiscountLimits;
use App\Modules\Sales\Queries\OutCategories;
use App\Modules\Sales\Queries\QuoteRules;
use App\Modules\Sales\Queries\ReceiptSettings;
use App\Modules\Sales\Queries\SaleCommands;
use App\Modules\Sales\Queries\SalesFigures;
use App\Modules\Sales\Queries\SalesOfferSales;
use App\Modules\Sales\Queries\TabRules;
use App\Modules\Sales\Queries\Tabs;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientAlerts;
use App\Support\Clients\ClientErasure;
use App\Support\Clients\ClientJournal;
use App\Support\Commands\ClientCommand;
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
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use App\Support\Offers\OfferSales;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BranchCodes::class);
    }

    public function boot(SettingsRegistry $registry, NotificationCatalog $catalog, ClientJournal $journal, ClientAlerts $alerts, ClientErasure $erasure, Navigation $navigation, HomeRegistry $home, CommandRegistry $commands, OfferSales $offerSales, MemberPagePanels $member): void
    {
        $offerSales->add(SalesOfferSales::class);
        // Le reçu part par e-mail au client une fois la vente enregistrée.
        Event::listen(SaleRecorded::class, EmailReceiptOnSale::class);
        // Un règlement d'ardoise : le client reçoit son ardoise à jour.
        Event::listen(TabPaid::class, EmailTabReceipt::class);
        // Une fiche fusionnée garde les ventes et l'ardoise du doublon.
        Event::listen(ClientsMerged::class, MoveSalesOnMerge::class);
        $navigation->add(new NavItem('sales', 'sales::sales.nav', 'sales.index', 'shopping-bag', ['sales.view'], order: 20, activeRoutes: 'sales.*'));
        // Ma caisse (accueil) : la caisse du poste, ouverte, sorties, fermeture. Le gérant et la direction
        // ont « Caisses » à la place : leur caisse, celles de la salle et les ardoises (maquettes validées).
        $navigation->add(new NavItem('sales-drawer', 'sales::sales.drawer.nav', 'drawer.index', 'banknote', ['sales.sell'], order: 21, activeRoutes: 'drawer.*', hiddenFor: ['sales.cash_out']));
        $navigation->add(new NavItem('sales-drawers', 'sales::sales.drawer.nav_manager', 'drawer.index', 'banknote', ['sales.cash_out'], order: 21, activeRoutes: 'drawer.*|tabs.*'));
        $navigation->add(new NavItem('sales-tabs', 'sales::sales.tab.nav', 'tabs.index', 'notebook-pen', ['sales.sell'], order: 22, activeRoutes: 'tabs.*', hiddenFor: ['sales.cash_out'],
            // Ardoises ouvertes depuis le délai du rappel, dans la salle regardée.
            badge: function (): ?int {
                $branchId = app(BranchContext::class)->id();

                return $branchId === null ? null : app(Tabs::class)->lateCount($branchId, app(TabRules::class)->remindDays($branchId));
            }));
        $navigation->add(new NavItem('sales-settings', 'sales::sales.receipt_settings.nav', 'settings.sales', 'receipt', ['sales.configure'], NavSection::Settings, 31, description: 'sales::sales.receipt_settings.nav_description'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'sales');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'sales');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'sales.list', class: SaleList::class);
        Livewire::addComponent(name: 'sales.desk', class: SaleDesk::class);
        Livewire::addComponent(name: 'sales.show', class: SaleShow::class);
        Livewire::addComponent(name: 'sales.settings', class: SalesSettings::class);
        Livewire::addComponent(name: 'sales.tabs', class: TabBoard::class);
        // Sur le téléphone du client : son ardoise en haut, ses reçus en bas.
        Livewire::addComponent(name: 'sales.member-tab', class: MemberTab::class);
        Livewire::addComponent(name: 'sales.member-receipts', class: MemberReceipts::class);
        $member->add('sales.member-tab', MemberPagePanels::TOP);
        $member->add('sales.member-receipts', MemberPagePanels::BOTTOM);
        if ($this->app->runningInConsole()) {
            $this->commands([SendTabRemindersCommand::class, RemindOpenCashSessionsCommand::class]);
        }
        // Sur la fiche, les ventes vivent dans le journal ; « Vendre » est dans l'en-tête.
        $journal->add('sales', SalesJournal::class, 'sales.view', 'shopping-bag');
        // En tête de fiche : ce qui reste à payer.
        $alerts->add(SalesAlerts::class, 'sales.view');
        // Pas d'effacement d'un client qui doit encore quelque chose.
        $erasure->add(SalesErasureCheck::class);

        Livewire::addComponent(name: 'sales.home-my-day', class: HomeMyDay::class);
        Livewire::addComponent(name: 'sales.home-hourly', class: HomeHourly::class);
        Livewire::addComponent(name: 'sales.home-recent', class: HomeRecent::class);
        $home->panel(
            new HomePanel('sales.my-day', 'sales.home-my-day', [HomeKind::Desk], HomeColumn::Side, 20, ['sales.sell']),
            new HomePanel('sales.hourly', 'sales.home-hourly', [HomeKind::Manager], HomeColumn::Main, 20, ['sales.view']),
            new HomePanel('sales.recent', 'sales.home-recent', [HomeKind::Desk], HomeColumn::Main, 20, ['sales.view']),
        );
        $home->figures(SalesFigures::class);

        // Barre de commande : une vente par son numéro, vendre (à un client trouvé ou non).
        $commands->source(SaleCommands::class);
        $commands->action(new CommandAction(
            'sales.create', 'sales::sales.command.new', 'sales.create', 'shopping-bag',
            abilities: ['sales.sell'], keywords: 'sales::sales.command.keywords', shortcut: 'mod+shift+s', order: 10, suggested: true,
        ));
        $commands->client(new ClientCommand('sales.sell', 'sales::sales.command.sell_to', 'sales.create', 'shopping-bag', abilities: ['sales.sell'], shortcut: 'mod+shift+s', order: 10));

        $registry->declare(
            // Remise maximale accordée à la caisse, en % du sous-total.
            new SettingDefinition(DiscountLimits::MAX, SettingType::Integer, DiscountLimits::DEFAULT_MAX, SettingScope::Branch, 0, 100),
            // Ce que l'accueil accorde sans code ; au-delà, jusqu'au plafond, le gérant tape son code.
            new SettingDefinition(DiscountLimits::FREE, SettingType::Integer, DiscountLimits::DEFAULT_FREE, SettingScope::Branch, 0, 100),
            // Autoriser une vente dont tout n'est pas encaissé tout de suite (reste à payer).
            new SettingDefinition('sales.allow_credit', SettingType::Boolean, false, SettingScope::Branch),
            // Le reçu (Réglages › Caisse) : papier, en-tête, message du bas, envoi par e-mail.
            new SettingDefinition(ReceiptSettings::FORMAT, SettingType::String, ReceiptSettings::DEFAULT_FORMAT, SettingScope::Branch),
            new SettingDefinition(ReceiptSettings::NAME, SettingType::String, '', SettingScope::Branch),
            new SettingDefinition(ReceiptSettings::TAX_ID, SettingType::String, '', SettingScope::Branch),
            new SettingDefinition(ReceiptSettings::PHONE, SettingType::String, '', SettingScope::Branch),
            new SettingDefinition(ReceiptSettings::FOOTER, SettingType::String, '', SettingScope::Branch),
            new SettingDefinition(ReceiptSettings::EMAIL, SettingType::Boolean, ReceiptSettings::DEFAULT_EMAIL, SettingScope::Branch),
            // L'ardoise : permise, plafond par client (unités mineures), rappel au client après N jours.
            new SettingDefinition(TabRules::ENABLED, SettingType::Boolean, TabRules::DEFAULT_ENABLED, SettingScope::Branch),
            new SettingDefinition(TabRules::LIMIT, SettingType::Integer, TabRules::DEFAULT_LIMIT, SettingScope::Branch, 1),
            new SettingDefinition(TabRules::REMIND, SettingType::Integer, TabRules::DEFAULT_REMIND, SettingScope::Branch, 1, 60),
            // Le pro-forma : sa validité et la garantie de ses prix pendant ce temps.
            new SettingDefinition(QuoteRules::DAYS, SettingType::Integer, QuoteRules::DEFAULT_DAYS, SettingScope::Branch, QuoteRules::DAYS_MIN, QuoteRules::DAYS_MAX),
            new SettingDefinition(QuoteRules::HOLD, SettingType::Boolean, QuoteRules::DEFAULT_HOLD, SettingScope::Branch),
            // La journée de caisse : seuil du code du gérant pour une sortie, écart toléré, écart qui
            // prévient la direction (unités mineures), heure du rappel d'une caisse encore ouverte.
            new SettingDefinition(CashRules::OUT_CODE, SettingType::Integer, CashRules::DEFAULT_OUT_CODE, SettingScope::Branch, 0),
            new SettingDefinition(CashRules::GAP_TOLERANCE, SettingType::Integer, CashRules::DEFAULT_GAP_TOLERANCE, SettingScope::Branch, 0),
            new SettingDefinition(CashRules::GAP_DIRECTION, SettingType::Integer, CashRules::DEFAULT_GAP_DIRECTION, SettingScope::Branch, 0),
            new SettingDefinition(CashRules::REMIND_HOUR, SettingType::Integer, CashRules::DEFAULT_REMIND_HOUR, SettingScope::Branch, 12, 24),
            // Les catégories de sortie (liste JSON) ; vide : les six de NOGYM.
            new SettingDefinition(OutCategories::KEY, SettingType::String, '', SettingScope::Branch),
            // Les moyens de paiement acceptés au comptoir, salle par salle (tous par défaut).
            ...array_map(fn (PaymentMethod $m): SettingDefinition => new SettingDefinition(AcceptedMethods::key($m), SettingType::Boolean, true, SettingScope::Branch), PaymentMethod::desk()),
        );

        $catalog->declare(
            new EventDefinition('sales.sale_refunded', SaleRefunded::class, 'sales', ['reference', 'amount', 'reason'], ['amount_minor'], defaultRules: [
                new Rule(
                    'sales.sale_refunded.direction',
                    'sales.sale_refunded',
                    [Recipient::role('manager'), Recipient::role('director'), Recipient::role('owner')],
                    [Channel::InApp],
                    allBranches: true,
                ),
            ]),
            // Une vente annulée dans les 15 minutes : le gérant de la salle le voit.
            new EventDefinition(SaleCancelled::KEY, SaleCancelled::class, 'sales', ['reference', 'amount', 'reason'], ['amount_minor'], defaultRules: [
                new Rule('sales.sale_cancelled.manager', SaleCancelled::KEY, [Recipient::role('manager')], [Channel::InApp]),
            ]),
            // L'accueil n'a pas pu mettre un produit sur une ardoise (plafond) : le gérant le voit.
            new EventDefinition(TabLimitReached::KEY, TabLimitReached::class, 'sales', ['client', 'due', 'limit', 'amount'], ['due_minor'], defaultRules: [
                new Rule(TabLimitReached::KEY.'.manager', TabLimitReached::KEY, [Recipient::role('manager')], [Channel::InApp]),
            ]),
            // La journée de caisse : fond différent à l'ouverture, écart à la fermeture (gérant ; au-delà
            // du seuil, direction), caisse encore ouverte le soir.
            new EventDefinition(CashFloatDiffers::KEY, CashFloatDiffers::class, 'sales', ['staff', 'float', 'proposed'], ['gap_minor'], defaultRules: [
                new Rule(CashFloatDiffers::KEY.'.manager', CashFloatDiffers::KEY, [Recipient::role('manager')], [Channel::InApp]),
            ]),
            new EventDefinition(CashGapReported::KEY, CashGapReported::class, 'sales', ['staff', 'gap', 'reason'], ['gap_minor'], defaultRules: [
                new Rule(CashGapReported::KEY.'.manager', CashGapReported::KEY, [Recipient::role('manager')], [Channel::InApp]),
            ]),
            new EventDefinition(CashGapLarge::KEY, CashGapLarge::class, 'sales', ['staff', 'gap', 'reason'], ['gap_minor'], defaultRules: [
                new Rule(CashGapLarge::KEY.'.direction', CashGapLarge::KEY, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], allBranches: true),
            ]),
            new EventDefinition(CashLeftOpen::KEY, CashLeftOpen::class, 'sales', ['staff', 'since'], [], defaultRules: [
                new Rule(CashLeftOpen::KEY.'.manager', CashLeftOpen::KEY, [Recipient::role('manager')], [Channel::InApp]),
            ]),
            // Les gestes qui demandent le code du gérant, et ce qui part chez le client : la direction ou le gérant.
            new EventDefinition(CashOutLarge::KEY, CashOutLarge::class, 'sales', ['staff', 'amount', 'category', 'reason', 'approver'], ['amount_minor'], defaultRules: [
                new Rule(CashOutLarge::KEY.'.direction', CashOutLarge::KEY, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], allBranches: true),
            ]),
            new EventDefinition(DiscountGranted::KEY, DiscountGranted::class, 'sales', ['reference', 'discount', 'percent', 'reason', 'approver'], ['discount_minor', 'percent'], defaultRules: [
                new Rule(DiscountGranted::KEY.'.direction', DiscountGranted::KEY, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], allBranches: true),
            ]),
            new EventDefinition(CreditNoteIssued::KEY, CreditNoteIssued::class, 'sales', ['reference', 'invoice', 'customer', 'amount', 'reason'], ['amount_minor'], defaultRules: [
                new Rule(CreditNoteIssued::KEY.'.direction', CreditNoteIssued::KEY, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], allBranches: true),
            ]),
            new EventDefinition(TabReminded::KEY, TabReminded::class, 'sales', ['client', 'due', 'days'], ['due_minor', 'days'], defaultRules: [
                new Rule(TabReminded::KEY.'.manager', TabReminded::KEY, [Recipient::role('manager')], [Channel::InApp]),
            ]),
        );
    }
}
