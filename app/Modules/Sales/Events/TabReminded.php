<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un rappel d'ardoise parti par e-mail chez le client : le gérant sait qui doit encore.
 */
final readonly class TabReminded implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.tab_reminded';

    public function __construct(
        public int $branchId,
        public string $client,
        public string $due,
        public int $dueMinor,
        public int $days,
        public string $link,
        public ?int $by,
    ) {}

    public function notificationKey(): string
    {
        return self::KEY;
    }

    public function notificationBranchId(): int
    {
        return $this->branchId;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return $this->by;
    }

    public function notificationData(): array
    {
        return [
            'client' => $this->client,
            'due' => $this->due,
            'due_minor' => $this->dueMinor,
            'days' => $this->days,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
