<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class StaffInvited implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $staffId, public ?int $invitedBy) {}

    public function notificationKey(): string
    {
        return 'identity.staff_invited';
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
        return [];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
