<?php

declare(strict_types=1);

namespace App\Modules\Access\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * La salle approche de sa capacité (90 % des places réglées) : le gérant le sait, une fois par
 * heure au plus. Rien n'est bloqué.
 */
final readonly class RoomAlmostFull implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'access.almost_full';

    public function __construct(
        public int $branchId,
        public string $branch,
        public int $inside,
        public int $capacity,
        public string $link,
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
        return null;
    }

    public function notificationData(): array
    {
        return ['branch' => $this->branch, 'inside' => (string) $this->inside, 'capacity' => (string) $this->capacity, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
