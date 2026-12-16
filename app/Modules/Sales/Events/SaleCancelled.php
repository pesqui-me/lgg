<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le vendeur vient d'annuler sa vente, dans les 15 minutes. Le gérant le voit (par défaut).
 */
final readonly class SaleCancelled implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.sale_cancelled';

    public function __construct(
        public int $saleId,
        public int $branchId,
        public string $reference,
        public string $amount,
        public int $amountMinor,
        public string $reason,
        public ?int $cancelledBy,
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
        return $this->cancelledBy;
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
