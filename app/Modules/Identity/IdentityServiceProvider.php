<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Support\Branches\BranchContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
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
    }
}
