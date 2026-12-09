<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Events\StaffInvited;
use App\Modules\Identity\Events\StaffRoleAssigned;
use App\Modules\Identity\Events\StaffSuspended;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Identity\Queries\StaffDirectoryQuery;
use App\Support\Branches\BranchContext;
use App\Support\Notifications\Channel;
use App\Support\Notifications\Condition;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StaffDirectory::class, StaffDirectoryQuery::class);
    }

    public function boot(NotificationCatalog $catalog): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'identity');

        // Gate::allows('organization.manage_branch_settings') vérifie la permission
        // dans la succursale courante (ou au niveau organisation si aucune).
        Gate::before(function (mixed $user, string $ability): ?bool {
            $permission = Permission::tryFrom($ability);
            if (! $user instanceof Staff || $permission === null) {
                return null;
            }

            return app(StaffAccess::class)->allows($user, $permission, app(BranchContext::class)->id());
        });

        $catalog->declare(
            new EventDefinition('identity.staff_invited', StaffInvited::class, 'identity', defaultRules: [
                new Rule('identity.staff_invited.subject', 'identity.staff_invited', [Recipient::subject()], [Channel::Mail], mandatory: true),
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
