<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un avoir qui annule une facture : la direction le voit.
 */
final readonly class CreditNoteIssued implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.credit_note_issued';

    public function __construct(
        public int $branchId,
        public string $reference,
        public string $invoice,
        public string $customer,
        public string $amount,
        public int $amountMinor,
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
            'reference' => $this->reference,
            'invoice' => $this->invoice,
            'customer' => $this->customer,
            'amount' => $this->amount,
            'amount_minor' => $this->amountMinor,
            'reason' => $this->reason,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
