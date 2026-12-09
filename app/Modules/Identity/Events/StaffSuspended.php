<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class StaffSuspended implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $staffId, public ?int $suspendedBy) {}

    public function notificationKey(): string
    {
        return 'identity.staff_suspended';
    }

    public function notificationBranchId(): ?int
    {
        return null;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return $this->staffId;
    }

    public function notificationData(): array
    {
        return ['staff_id' => $this->staffId];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
