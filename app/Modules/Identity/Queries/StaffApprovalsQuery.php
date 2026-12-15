<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Actions\CheckApprovalPin;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Models\Staff;

final readonly class StaffApprovalsQuery implements StaffApprovals
{
    public function __construct(private StaffAccess $access, private CheckApprovalPin $check) {}

    public function approvers(int $branchId, string $ability): array
    {
        $permission = Permission::tryFrom($ability);
        if ($permission === null) {
            return [];
        }

        return Staff::query()->whereNotNull('station_pin')->orderBy('name')->get()
            ->filter(fn (Staff $staff): bool => $this->access->allows($staff, $permission, $branchId))
            ->mapWithKeys(fn (Staff $staff): array => [$staff->id => $staff->name])
            ->all();
    }

    public function approve(int $staffId, string $pin, int $branchId, string $ability): void
    {
        $this->check->handle($staffId, $pin, $branchId, $ability);
    }

    public function allows(int $staffId, int $branchId, string $ability): bool
    {
        $permission = Permission::tryFrom($ability);
        $staff = Staff::query()->find($staffId);

        return $permission !== null && $staff !== null && $this->access->allows($staff, $permission, $branchId);
    }
}
