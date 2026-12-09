<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Events\StaffSuspended;
use App\Modules\Identity\Exceptions\StaffActionRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bloque un compte : plus de connexion, plus aucune permission. L'historique reste.
 */
final readonly class SuspendStaff
{
    public function __construct(private StaffAccess $access) {}

    public function handle(Staff $staff, Staff $actor): void
    {
        if ($staff->is($actor)) {
            throw StaffActionRefused::onSelf();
        }
        if (! $this->access->allows($actor, Permission::IdentityManageStaff)) {
            throw StaffActionRefused::notAllowed();
        }
        if ($staff->isSuspended()) {
            return;
        }

        DB::transaction(function () use ($staff, $actor): void {
            if ($this->access->hasRole($staff, Role::Owner) && $this->access->activeOwnersCount() <= 1) {
                throw StaffActionRefused::lastOwner();
            }

            $staff->suspended_at = CarbonImmutable::now();
            $staff->setRememberToken(null);
            $staff->save();

            StaffSuspended::dispatch($staff->id, $actor->id);
        });
    }
}
