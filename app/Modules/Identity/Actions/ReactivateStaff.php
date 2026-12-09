<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Events\StaffReactivated;
use App\Modules\Identity\Exceptions\StaffActionRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;

final readonly class ReactivateStaff
{
    public function __construct(private StaffAccess $access) {}

    public function handle(Staff $staff, Staff $actor): void
    {
        if (! $this->access->allows($actor, Permission::IdentityManageStaff)) {
            throw StaffActionRefused::notAllowed();
        }
        if (! $staff->isSuspended()) {
            return;
        }

        $staff->suspended_at = null;
        $staff->save();

        StaffReactivated::dispatch($staff->id, $actor->id);
    }
}
