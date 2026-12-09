<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use App\Modules\Identity\Enums\Role;
use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class StaffRoleAssigned implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $staffId, public ?int $branchId, public Role $role, public ?Role $previous, public ?int $assignedBy) {}

    public function notificationKey(): string
    {
        return 'identity.staff_role_assigned';
    }

    public function notificationBranchId(): ?int
    {
        return $this->branchId;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return $this->staffId;
    }

    public function notificationData(): array
    {
        return ['role' => $this->role->value, 'had_role' => $this->previous === null ? 0 : 1];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
