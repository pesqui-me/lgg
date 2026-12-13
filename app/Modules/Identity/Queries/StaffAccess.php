<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\StaffAssignment;

/**
 * Qui peut faire quoi, et où. Un compte suspendu ne peut rien.
 */
final readonly class StaffAccess
{
    /**
     * Succursales visibles ; null = toutes (rôle d'organisation).
     *
     * @return list<int>|null
     */
    public function branchIds(Staff $staff): ?array
    {
        if ($staff->isSuspended()) {
            return [];
        }

        $ids = [];
        foreach ($this->assignments($staff) as $assignment) {
            if ($assignment->branch_id === null) {
                return null;
            }
            $ids[] = $assignment->branch_id;
        }

        sort($ids);

        return $ids;
    }

    /**
     * $branchId null = action au niveau de l'organisation : seuls les rôles d'organisation comptent.
     */
    public function allows(Staff $staff, Permission $permission, ?int $branchId = null): bool
    {
        if ($staff->isSuspended()) {
            return false;
        }

        foreach ($this->assignments($staff) as $assignment) {
            $applies = $assignment->branch_id === null || $assignment->branch_id === $branchId;
            if ($applies && in_array($permission, $assignment->role->defaultPermissions(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * L'acteur peut-il donner (ou retirer) ce rôle dans cette succursale ?
     * Propriétaire : tout. Direction : tout sauf propriétaire. Gérant : caisse, accueil et coach
     * dans ses succursales.
     */
    public function canManageRole(Staff $actor, Role $role, ?int $branchId): bool
    {
        if ($role === Role::Owner) {
            return $this->hasRole($actor, Role::Owner);
        }

        if ($this->allows($actor, Permission::IdentityManageStaff)) {
            return true;
        }

        return $branchId !== null
            && in_array($role, [Role::Cashier, Role::Reception, Role::Coach], true)
            && $this->allows($actor, Permission::IdentityManageBranchStaff, $branchId);
    }

    /**
     * L'acteur peut-il agir sur le compte de cette personne (débloquer, effacer son code de
     * poste) ? Direction et propriétaire : tout le monde ; gérant : la caisse, l'accueil et les
     * coachs de ses succursales.
     */
    public function canManagePerson(Staff $actor, Staff $target): bool
    {
        if ($actor->isSuspended() || $actor->id === $target->id) {
            return false;
        }

        if ($this->allows($actor, Permission::IdentityManageStaff)) {
            return ! $this->hasRole($target, Role::Owner) || $this->hasRole($actor, Role::Owner);
        }

        foreach ($this->assignments($target) as $assignment) {
            if ($assignment->branch_id !== null
                && in_array($assignment->role, [Role::Cashier, Role::Reception, Role::Coach], true)
                && $this->allows($actor, Permission::IdentityManageBranchStaff, $assignment->branch_id)) {
                return true;
            }
        }

        return false;
    }

    public function hasRole(Staff $staff, Role $role): bool
    {
        if ($staff->isSuspended()) {
            return false;
        }

        foreach ($this->assignments($staff) as $assignment) {
            if ($assignment->role === $role) {
                return true;
            }
        }

        return false;
    }

    public function activeOwnersCount(): int
    {
        return StaffAssignment::query()
            ->where('role', Role::Owner->value)
            ->whereHas('staff', fn ($q) => $q->whereNull('suspended_at'))
            ->distinct()
            ->count('staff_id');
    }

    /**
     * @return iterable<StaffAssignment>
     */
    private function assignments(Staff $staff): iterable
    {
        return $staff->assignments()->get();
    }
}
