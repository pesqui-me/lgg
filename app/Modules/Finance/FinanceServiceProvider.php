<?php

declare(strict_types=1);

namespace App\Modules\Finance;

use App\Modules\Finance\Console\RemindBillsCommand;
use App\Modules\Finance\Console\RemindHeldCashCommand;
use App\Modules\Finance\Events\ApprovalAnswered;
use App\Modules\Finance\Events\ApprovalAsked;
use App\Modules\Finance\Events\BillDue;
use App\Modules\Finance\Events\BudgetReached;
use App\Modules\Finance\Events\CashHeldLong;
use App\Modules\Finance\Listeners\RecordCashHandover;
use App\Modules\Finance\Listeners\RecordCashOut;
use App\Modules\Finance\Listeners\RecordOnlinePayment;
use App\Modules\Finance\Listeners\RecordSalePayment;
use App\Modules\Finance\Livewire\ApprovalsPanel;
use App\Modules\Finance\Livewire\BillsPage;
use App\Modules\Finance\Livewire\BudgetsPage;
use App\Modules\Finance\Livewire\ExpensesPage;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Livewire\TreasuryPage;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Sales\Events\CashHandedOver;
use App\Modules\Sales\Events\CashOutRecorded;
use App\Modules\Sales\Events\SalePaymentTaken;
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
 * Trésorerie (module 5, cœur) : les comptes où se trouve l'argent, le registre en ajout seul, et les
 * encaissements de la caisse et du site rangés automatiquement sur le bon compte.
 */
final class FinanceServiceProvider extends ServiceProvider
{
    public function boot(Navigation $navigation, SettingsRegistry $registry, NotificationCatalog $catalog): void
    {
        $navigation->add(new NavItem('finance', 'finance::finance.nav', 'finance.overview', 'vault', ['finance.view'], order: 35, activeRoutes: 'finance.*'));
        $navigation->add(new NavItem('finance-settings', 'finance::finance.settings.nav', 'settings.finance', 'vault', ['finance.configure'], NavSection::Settings, 33, description: 'finance::finance.settings.nav_description'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'finance');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'finance');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'finance.treasury', class: TreasuryPage::class);
        Livewire::addComponent(name: 'finance.settings', class: FinanceSettings::class);
        Livewire::addComponent(name: 'finance.expenses', class: ExpensesPage::class);
        Livewire::addComponent(name: 'finance.approvals', class: ApprovalsPanel::class);
        Livewire::addComponent(name: 'finance.bills', class: BillsPage::class);
        Livewire::addComponent(name: 'finance.budgets', class: BudgetsPage::class);

        Event::listen(SalePaymentTaken::class, RecordSalePayment::class);
        Event::listen(PaymentSucceeded::class, RecordOnlinePayment::class);
        Event::listen(CashHandedOver::class, RecordCashHandover::class);
        Event::listen(CashOutRecorded::class, RecordCashOut::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RemindHeldCashCommand::class, RemindBillsCommand::class]);
        }

        $registry->declare(
            // Les espèces remises à la fermeture vont directement au coffre de la salle, plutôt qu'« en main ».
            new SettingDefinition(FinanceRules::CASH_TO_SAFE, SettingType::Boolean, false, SettingScope::Branch),
            // Après combien de jours l'argent gardé en main prévient la direction (0 : jamais).
            new SettingDefinition(FinanceRules::HELD_DAYS, SettingType::Integer, FinanceRules::DEFAULT_HELD_DAYS, SettingScope::Branch, 0, 30),
            // Au-delà de ce montant, un justificatif est demandé pour une dépense (jamais exigé ; 0 : jamais).
            new SettingDefinition(FinanceRules::RECEIPT_FROM, SettingType::Integer, FinanceRules::DEFAULT_RECEIPT_FROM, SettingScope::Branch, 0, 1_000_000),
            // Combien de jours avant l'échéance d'une dépense qui revient on prévient.
            new SettingDefinition(FinanceRules::BILL_DAYS, SettingType::Integer, FinanceRules::DEFAULT_BILL_DAYS, SettingScope::Branch, 0, 31),
            // À quel pourcentage d'un budget on prévient avant le dépassement (0 : seulement au dépassement).
            new SettingDefinition(FinanceRules::BUDGET_WARN, SettingType::Integer, FinanceRules::DEFAULT_BUDGET_WARN, SettingScope::Branch, 0, 100),
            // Qui accorde une dépense : interrupteur des paliers, les deux seuils, et pour chaque palier
            // « demander avant » (sinon : payer puis faire valider).
            new SettingDefinition(ApprovalRules::ON, SettingType::Boolean, true, SettingScope::Branch),
            new SettingDefinition(ApprovalRules::FREE_BELOW, SettingType::Integer, ApprovalRules::DEFAULT_FREE, SettingScope::Branch, 0, 100_000_000),
            new SettingDefinition(ApprovalRules::MANAGER_TO, SettingType::Integer, ApprovalRules::DEFAULT_MANAGER, SettingScope::Branch, 0, 100_000_000),
            new SettingDefinition(ApprovalRules::MID_BEFORE, SettingType::Boolean, false, SettingScope::Branch),
            new SettingDefinition(ApprovalRules::HIGH_BEFORE, SettingType::Boolean, true, SettingScope::Branch),
        );

        $catalog->declare(
            new EventDefinition(CashHeldLong::KEY, CashHeldLong::class, 'finance', ['holder', 'amount', 'days'], ['amount_minor', 'days'], defaultRules: [
                new Rule(CashHeldLong::KEY.'.direction', CashHeldLong::KEY, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], Importance::Action, allBranches: true),
                new Rule(CashHeldLong::KEY.'.holder', CashHeldLong::KEY, [Recipient::subject()], [Channel::InApp]),
            ]),
            new EventDefinition(ApprovalAsked::DIRECTION, ApprovalAsked::class, 'finance', ['by', 'what', 'amount'], ['amount_minor', 'before'], defaultRules: [
                new Rule(ApprovalAsked::DIRECTION.'.direction', ApprovalAsked::DIRECTION, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], Importance::Action, allBranches: true),
            ]),
            new EventDefinition(ApprovalAsked::MANAGER, ApprovalAsked::class, 'finance', ['by', 'what', 'amount'], ['amount_minor', 'before'], defaultRules: [
                new Rule(ApprovalAsked::MANAGER.'.manager', ApprovalAsked::MANAGER, [Recipient::role('manager')], [Channel::InApp], Importance::Action),
            ]),
            new EventDefinition(BillDue::KEY, BillDue::class, 'finance', ['what', 'amount', 'due'], ['amount_minor'], defaultRules: [
                new Rule(BillDue::KEY.'.direction', BillDue::KEY, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], Importance::Action, allBranches: true),
                new Rule(BillDue::KEY.'.manager', BillDue::KEY, [Recipient::role('manager')], [Channel::InApp], Importance::Action),
            ]),
            new EventDefinition(BudgetReached::KEY, BudgetReached::class, 'finance', ['what', 'pct', 'spent', 'budget'], ['spent_minor', 'pct'], defaultRules: [
                new Rule(BudgetReached::KEY.'.direction', BudgetReached::KEY, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], allBranches: true),
                new Rule(BudgetReached::KEY.'.manager', BudgetReached::KEY, [Recipient::role('manager')], [Channel::InApp]),
            ]),
            new EventDefinition(BudgetReached::KEY_OVER, BudgetReached::class, 'finance', ['what', 'pct', 'spent', 'budget'], ['spent_minor', 'pct'], defaultRules: [
                new Rule(BudgetReached::KEY_OVER.'.direction', BudgetReached::KEY_OVER, [Recipient::role('director'), Recipient::role('owner')], [Channel::InApp], allBranches: true),
                new Rule(BudgetReached::KEY_OVER.'.manager', BudgetReached::KEY_OVER, [Recipient::role('manager')], [Channel::InApp]),
            ]),
            new EventDefinition(ApprovalAnswered::GRANTED, ApprovalAnswered::class, 'finance', ['by', 'what', 'amount'], ['before'], defaultRules: [
                new Rule(ApprovalAnswered::GRANTED.'.subject', ApprovalAnswered::GRANTED, [Recipient::subject()], [Channel::InApp]),
            ]),
            new EventDefinition(ApprovalAnswered::REFUSED, ApprovalAnswered::class, 'finance', ['by', 'what', 'amount'], ['before'], defaultRules: [
                new Rule(ApprovalAnswered::REFUSED.'.subject', ApprovalAnswered::REFUSED, [Recipient::subject()], [Channel::InApp]),
            ]),
        );
    }
}
