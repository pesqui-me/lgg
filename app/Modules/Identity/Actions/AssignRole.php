<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Events\StaffRoleAssigned;
use App\Modules\Identity\Exceptions\StaffActionRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\StaffAssignment;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Organization\Contracts\Branches;
use Illuminate\Support\Facades\DB;

/**
 * Donne un rôle dans une succursale (ou dans toute l'organisation). Un seul rôle par
 * succursale et par personne : un nouveau rôle remplace l'ancien.
 */
final readonly class AssignRole
{
    public function __construct(
        private Branches $branches,
        private StaffAccess $access,
    ) {}

    public function handle(Staff $staff, Role $role, ?int $branchId, ?Staff $actor = null): StaffAssignment
    {
        if ($role->isOrganizationWide() && $branchId !== null) {
            throw StaffActionRefused::organizationRoleHasNoBranch();
        }
        if (! $role->isOrganizationWide() && $branchId === null) {
            throw StaffActionRefused::branchRequired();
        }
        if ($branchId !== null && ! $this->branches->exists($branchId)) {
            throw StaffActionRefused::unknownBranch($branchId);
        }
        if ($actor !== null && ! $this->access->canManageRole($actor, $role, $branchId)) {
            throw StaffActionRefused::notAllowed();
        }

        return DB::transaction(function () use ($staff, $role, $branchId, $actor): StaffAssignment {
            $assignment = StaffAssignment::query()
                ->where('staff_id', $staff->id)
                ->where('branch_id', $branchId)
                ->lockForUpdate()
                ->first();

            $previous = $assignment?->role;
            if ($previous === Role::Owner && $role !== Role::Owner && $this->access->activeOwnersCount() <= 1) {
                throw StaffActionRefused::lastOwner();
            }

            $assignment ??= new StaffAssignment(['staff_id' => $staff->id, 'branch_id' => $branchId]);
            $assignment->role = $role;
            $assignment->save();

            if ($previous !== $role) {
                StaffRoleAssigned::dispatch($staff->id, $branchId, $role, $previous, $actor?->id);
            }

            return $assignment;
        });
    }
}
