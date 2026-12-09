<?php

declare(strict_types=1);

namespace App\Modules\Organization\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class BranchCreated implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $branchId,
        public string $code,
        public ?int $createdBy,
    ) {}

    public function notificationKey(): string
    {
        return 'organization.branch_created';
    }

    public function notificationBranchId(): ?int
    {
        return $this->branchId;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return null;
    }

    public function notificationData(): array
    {
        return ['code' => $this->code];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
