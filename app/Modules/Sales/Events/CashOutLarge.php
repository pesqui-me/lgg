<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une sortie de caisse au-delà du seuil, accordée avec le code du gérant : la direction la voit.
 */
final readonly class CashOutLarge implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.cash_out_large';

    public function __construct(
        public int $branchId,
        public string $staff,
        public string $amount,
        public int $amountMinor,
        public string $category,
        public string $reason,
        public string $approver,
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
            'amount' => $this->amount,
            'amount_minor' => $this->amountMinor,
            'category' => $this->category,
            'reason' => $this->reason,
            'approver' => $this->approver,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
