<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Events\StaffRoleRevoked;
use App\Modules\Identity\Exceptions\StaffActionRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\StaffAssignment;
use App\Modules\Identity\Queries\StaffAccess;
use Illuminate\Support\Facades\DB;

/**
 * Retire le rôle d'une personne dans une succursale (ou son rôle d'organisation).
 */
final readonly class RevokeRole
{
    public function __construct(private StaffAccess $access) {}

    public function handle(Staff $staff, ?int $branchId, ?Staff $actor = null): void
    {
        DB::transaction(function () use ($staff, $branchId, $actor): void {
            $assignment = StaffAssignment::query()
                ->where('staff_id', $staff->id)
                ->where('branch_id', $branchId)
                ->lockForUpdate()
                ->first();

            if ($assignment === null) {
                return;
            }
            if ($actor !== null && ! $this->access->canManageRole($actor, $assignment->role, $branchId)) {
                throw StaffActionRefused::notAllowed();
            }
            if ($assignment->role === Role::Owner && $this->access->activeOwnersCount() <= 1) {
                throw StaffActionRefused::lastOwner();
            }

            $role = $assignment->role;
            $assignment->delete();

            StaffRoleRevoked::dispatch($staff->id, $branchId, $role, $actor?->id);
        });
    }
}
