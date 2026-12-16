<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une remise au-delà de ce que l'accueil accorde seule, avec le code du gérant : la direction la voit.
 */
final readonly class DiscountGranted implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.discount_granted';

    public function __construct(
        public int $branchId,
        public string $reference,
        public string $discount,
        public int $discountMinor,
        public int $percent,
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
            'reference' => $this->reference,
            'discount' => $this->discount,
            'discount_minor' => $this->discountMinor,
            'percent' => $this->percent,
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
