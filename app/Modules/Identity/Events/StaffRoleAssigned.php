<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use App\Modules\Identity\Enums\Role;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class StaffRoleAssigned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $staffId, public ?int $branchId, public Role $role, public ?Role $previous, public ?int $assignedBy) {}
}
