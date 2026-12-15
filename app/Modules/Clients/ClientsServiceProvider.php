<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Modules\Clients\Console\PurgePreRegistrationsCommand;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Livewire\ClientCardPanel;
use App\Modules\Clients\Livewire\ClientConsentsPanel;
use App\Modules\Clients\Livewire\ClientDocumentsPanel;
use App\Modules\Clients\Livewire\ClientEraseDialog;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientGroupsPanel;
use App\Modules\Clients\Livewire\ClientGroupsSettings;
use App\Modules\Clients\Livewire\ClientImportPage;
use App\Modules\Clients\Livewire\ClientJournalPanel;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Livewire\ClientRegister;
use App\Modules\Clients\Livewire\MemberCardsPage;
use App\Modules\Clients\Livewire\PreRegister;
use App\Modules\Clients\Livewire\PreRegistrationSettings;
use App\Modules\Clients\Queries\ClientCommands;
use App\Modules\Clients\Queries\ClientDirectory;
use App\Modules\Clients\Queries\ClientFigures;
use App\Modules\Clients\Queries\ClientsEligibility;
use App\Modules\Clients\Queries\DocumentAlerts;
use App\Modules\Clients\Support\ClientPanels;
use App\Modules\Clients\Support\MemberPagePanels;
use App\Modules\Clients\Support\TypedClient;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Support\Clients\ClientAlerts;
use App\Support\Clients\ClientEligibility;
use App\Support\Clients\ClientErasure;
use App\Support\Clients\ClientJournal;
use App\Support\Commands\CommandAction;
use App\Support\Commands\CommandRegistry;
use App\Support\Home\HomeRegistry;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class ClientsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Clients::class, ClientDirectory::class);
        $this->app->bind(ClientEligibility::class, ClientsEligibility::class);
        $this->app->singleton(ClientPanels::class);
        $this->app->singleton(MemberPagePanels::class);
        $this->app->singleton(ClientJournal::class);
        $this->app->singleton(ClientAlerts::class);
        $this->app->singleton(ClientErasure::class);
    }

    public function boot(SettingsRegistry $registry, Navigation $navigation, HomeRegistry $home, CommandRegistry $commands, ClientPanels $panels, ClientAlerts $alerts): void
    {
        $navigation->add(new NavItem('clients', 'clients::clients.nav', 'clients.index', 'users', ['clients.view'], order: 10, activeRoutes: 'clients.*'));
        $navigation->add(new NavItem('clients-groups', 'clients::clients.groups.nav', 'settings.conventions', 'shield', ['clients.configure'], NavSection::Settings, 24, description: 'clients::clients.groups.nav_description'));
        $navigation->add(new NavItem('clients-import', 'clients::clients.import.nav', 'settings.clients-import', 'upload', ['clients.import'], NavSection::Settings, 26, description: 'clients::clients.import.nav_description'));
        $navigation->add(new NavItem('clients-pre', 'clients::clients.pre_settings.nav', 'settings.pre-registration', 'qr-code', ['organization.manage_branch_settings'], NavSection::Settings, 25, description: 'clients::clients.pre_settings.nav_description'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'clients');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'clients');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'clients.list', class: ClientList::class);
        Livewire::addComponent(name: 'clients.form', class: ClientForm::class);
        Livewire::addComponent(name: 'clients.register', class: ClientRegister::class);
        Livewire::addComponent(name: 'clients.pre-register', class: PreRegister::class);
        Livewire::addComponent(name: 'clients.pre-settings', class: PreRegistrationSettings::class);
        Livewire::addComponent(name: 'clients.groups-settings', class: ClientGroupsSettings::class);
        Livewire::addComponent(name: 'clients.groups', class: ClientGroupsPanel::class);
        Livewire::addComponent(name: 'clients.journal', class: ClientJournalPanel::class);
        Livewire::addComponent(name: 'clients.documents', class: ClientDocumentsPanel::class);
        Livewire::addComponent(name: 'clients.card', class: ClientCardPanel::class);
        Livewire::addComponent(name: 'clients.cards', class: MemberCardsPage::class);
        Livewire::addComponent(name: 'clients.import', class: ClientImportPage::class);
        Livewire::addComponent(name: 'clients.consents', class: ClientConsentsPanel::class);
        Livewire::addComponent(name: 'clients.erase', class: ClientEraseDialog::class);
        // Fiche : documents (sous le contact), carte de membre, convention et étiquettes, puis les
        // accords, avant les panneaux des autres modules. Le coach ne voit ni les pièces d'identité,
        // ni la carte, ni les accords.
        $panels->add('clients.documents', 'clients.manage', ClientPanels::ASIDE);
        $panels->add('clients.card', 'clients.manage', ClientPanels::ASIDE);
        $panels->add('clients.groups', 'clients.view', ClientPanels::ASIDE);
        $panels->add('clients.consents', 'clients.manage', ClientPanels::ASIDE);
        // En tête de fiche : une pièce expirée ou qui expire dans la semaine.
        $alerts->add(DocumentAlerts::class, 'clients.manage');
        $home->figures(ClientFigures::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PurgePreRegistrationsCommand::class]);
        }

        // Barre de commande : trouver un client, en créer un (la saisie devient son nom ou son téléphone).
        $commands->source(ClientCommands::class);
        $commands->action(new CommandAction(
            'clients.create', 'clients::clients.command.new', 'clients.create', 'user-plus',
            abilities: ['clients.manage'], keywords: 'clients::clients.command.keywords', shortcut: 'mod+shift+e',
            order: 20, suggested: true, termLabel: 'clients::clients.command.new_named', termParameter: 'q',
            termPattern: TypedClient::PATTERN,
        ));

        // Préfixe des codes clients (ex. « LG » → LG000123). Vide par défaut.
        $registry->declare(new SettingDefinition('clients.code_prefix', SettingType::String, ''));
        // Indicatif ajouté aux numéros saisis sans « + » (ex. « +229 »). Vide par défaut.
        $registry->declare(new SettingDefinition('clients.phone_prefix', SettingType::String, ''));
        // Pré-inscription par QR code (affiche du club) : ouverte par défaut, fermable par succursale.
        $registry->declare(new SettingDefinition('clients.pre_registration', SettingType::Boolean, true, SettingScope::Branch));
    }
}
