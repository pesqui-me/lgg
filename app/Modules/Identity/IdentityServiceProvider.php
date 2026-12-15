<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Console\CreateOwnerCommand;
use App\Modules\Identity\Console\InvitationLinkCommand;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Contracts\StationMode;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Events\StaffInvited;
use App\Modules\Identity\Events\StaffRoleAssigned;
use App\Modules\Identity\Events\StaffSuspended;
use App\Modules\Identity\Http\Middleware\EnforceStation;
use App\Modules\Identity\Http\Middleware\SetBranchContext;
use App\Modules\Identity\Http\Middleware\SetGuestLocale;
use App\Modules\Identity\Http\StationSession;
use App\Modules\Identity\Listeners\SendInvitationOnInvite;
use App\Modules\Identity\Livewire\BranchSwitcher;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Identity\Queries\StaffApprovalsQuery;
use App\Modules\Identity\Queries\StaffDirectoryQuery;
use App\Modules\Identity\Queries\StationModeQuery;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Support\Branches\BranchContext;
use App\Support\Commands\CommandAction;
use App\Support\Commands\CommandRegistry;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use App\Support\Notifications\Channel;
use App\Support\Notifications\Condition;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StaffDirectory::class, StaffDirectoryQuery::class);
        $this->app->bind(StationMode::class, StationModeQuery::class);
        $this->app->bind(StaffApprovals::class, StaffApprovalsQuery::class);
    }

    public function boot(NotificationCatalog $catalog, SettingsRegistry $settings, Navigation $navigation, CommandRegistry $commands): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'identity');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'identity');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([CreateOwnerCommand::class, InvitationLinkCommand::class]);
        }

        Livewire::addComponent(name: 'identity.branch-switcher', class: BranchSwitcher::class);
        // Les requêtes Livewire repassent par la succursale courante, comme la page d'origine.
        Livewire::addPersistentMiddleware([SetBranchContext::class, EnforceStation::class, SetGuestLocale::class]);

        // Le lien d'invitation est un e-mail technique (jeton), hors du moteur de notifications.
        Event::listen(StaffInvited::class, SendInvitationOnInvite::class);

        // Gate::allows('organization.manage_branch_settings') vérifie la permission
        // dans la succursale courante (ou au niveau organisation si aucune).
        Gate::before(function (mixed $user, string $ability): ?bool {
            $permission = Permission::tryFrom($ability);
            if (! $user instanceof Staff || $permission === null) {
                return null;
            }

            // Sur un poste d'accueil partagé : accueil et caisse seulement, quel que soit le rôle.
            if (StationSession::active() && ! in_array($permission, Permission::station(), true)) {
                return false;
            }

            return app(StaffAccess::class)->allows($user, $permission, app(BranchContext::class)->id());
        });

        // Code à 6 chiffres par e-mail sur un nouvel appareil : toujours pour les admins,
        // pour les gérants tant que ce réglage reste actif.
        $settings->declare(new SettingDefinition('identity.manager_login_code', SettingType::Boolean, true));
        // Verrouillage du poste d'accueil partagé après N minutes sans activité.
        $settings->declare(new SettingDefinition('identity.station_lock_minutes', SettingType::Integer, 5, SettingScope::Branch, 1, 60));

        $navigation->add(new NavItem('stations', 'identity::station.admin.title', 'stations.index', 'monitor-smartphone', [Permission::IdentityManageStations->value, Permission::IdentityManageBranchStaff->value], NavSection::Settings, 15, description: 'identity::station.admin.nav_description'));
        $commands->action(new CommandAction('account.show', 'identity::identity.command.account', 'account.show', 'user', keywords: 'identity::identity.command.account_keywords', order: 80));

        $catalog->declare(
            new EventDefinition('identity.staff_invited', StaffInvited::class, 'identity', defaultRules: [
                // Mot d'accueil dans la cloche ; le lien pour choisir son mot de passe part à part.
                new Rule('identity.staff_invited.subject', 'identity.staff_invited', [Recipient::subject()], [Channel::InApp], mandatory: true),
            ]),
            new EventDefinition('identity.staff_role_assigned', StaffRoleAssigned::class, 'identity', ['role'], ['had_role'], [
                // Pas à l'invitation (le message de bienvenue suffit) : seulement quand un rôle change.
                new Rule(
                    'identity.staff_role_assigned.subject',
                    'identity.staff_role_assigned',
                    [Recipient::subject()],
                    [Channel::InApp, Channel::Mail],
                    condition: new Condition('had_role', '=', 1),
                ),
            ]),
            new EventDefinition('identity.staff_suspended', StaffSuspended::class, 'identity', defaultRules: [
                new Rule('identity.staff_suspended.owners', 'identity.staff_suspended', [Recipient::role('owner')], [Channel::InApp], allBranches: true),
            ]),
        );
    }
}
