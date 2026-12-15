<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une caisse est encore ouverte à l'heure du rappel du soir : le gérant est prévenu, une fois. Rien n'est fermé tout seul.
 */
final readonly class CashLeftOpen implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.cash_left_open';

    public function __construct(
        public int $branchId,
        public string $staff,
        public string $since,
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
            'staff' => $this->staff,
            'since' => $this->since,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
