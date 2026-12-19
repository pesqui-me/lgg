<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Actions\IssueStaffBadge;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Data\StaffContact;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\StaffAssignment;

final readonly class StaffDirectoryQuery implements StaffDirectory
{
    public function __construct(private StaffAccess $access) {}

    public function activeIdsWithRole(Role $role, ?int $branchId): array
    {
        $ids = StaffAssignment::query()
            ->where('role', $role->value)
            ->when($branchId !== null, fn ($q) => $q->where(
                fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branchId),
            ))
            ->whereHas('staff', fn ($q) => $q->whereNull('suspended_at'))
            ->distinct()
            ->orderBy('staff_id')
            ->pluck('staff_id')
            ->all();

        return array_values(array_map(intval(...), $ids));
    }

    public function canSeeBranch(int $staffId, ?int $branchId): bool
    {
        $staff = Staff::query()->find($staffId);
        if ($staff === null || $staff->isSuspended()) {
            return false;
        }

        $visible = $this->access->branchIds($staff);

        return $visible === null || ($branchId !== null && in_array($branchId, $visible, true));
    }

    public function byBadge(string $scanned, int $branchId): ?int
    {
        if (! IssueStaffBadge::looksLike($scanned)) {
            return null;
        }
        $id = Staff::query()->where('badge_code', mb_strtoupper(trim($scanned)))->whereNull('suspended_at')->value('id');

        return is_int($id) && $this->canSeeBranch($id, $branchId) ? $id : null;
    }

    public function contact(int $staffId): ?StaffContact
    {
        $staff = Staff::query()->find($staffId);

        return $staff === null ? null : new StaffContact(
            $staff->id,
            $staff->name,
            $staff->email,
            $staff->locale,
            $staff->isSuspended(),
        );
    }

    public function names(array $staffIds): array
    {
        if ($staffIds === []) {
            return [];
        }

        // Un membre parti signe encore ce qu'il a fait.
        return Staff::withTrashed()->whereIn('id', array_values(array_unique($staffIds)))->pluck('name', 'id')
            ->map(fn (mixed $name): string => (string) $name)
            ->all();
    }

    public function rolesIn(int $staffId, ?int $branchId): array
    {
        $roles = StaffAssignment::query()
            ->where('staff_id', $staffId)
            ->where(fn ($q) => $q->whereNull('branch_id')->when(
                $branchId !== null,
                fn ($w) => $w->orWhere('branch_id', $branchId),
            ))
            ->get()
            ->map(fn (StaffAssignment $a): Role => $a->role)
            ->unique()
            ->all();

        // Ordre de l'énumération : propriétaire, direction, gérant, caisse, accueil, coach.
        return array_values(array_filter(Role::cases(), fn (Role $r): bool => in_array($r, $roles, true)));
    }
}
