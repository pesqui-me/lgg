<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une vente vient d'être remboursée. La direction en est prévenue selon ses règles.
 */
final readonly class SaleRefunded implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $saleId,
        public int $branchId,
        public string $reference,
        public string $amount,
        public int $amountMinor,
        public string $reason,
        public ?int $refundedBy,
    ) {}

    public function notificationKey(): string
    {
        return 'sales.sale_refunded';
    }

    public function notificationBranchId(): int
    {
        return $this->branchId;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return $this->refundedBy;
    }

    public function notificationData(): array
    {
        return ['reference' => $this->reference, 'amount' => $this->amount, 'reason' => $this->reason, 'amount_minor' => $this->amountMinor];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
