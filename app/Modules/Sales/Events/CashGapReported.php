<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une caisse fermée avec un écart au-delà de l'écart toléré : le gérant voit l'écart et l'explication.
 */
final readonly class CashGapReported implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.cash_gap';

    public function __construct(
        public int $branchId,
        public string $staff,
        public string $gap,
        public int $gapMinor,
        public string $reason,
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
            'gap' => $this->gap,
            'gap_minor' => $this->gapMinor,
            'reason' => $this->reason,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
