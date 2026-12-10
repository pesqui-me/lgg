<?php

declare(strict_types=1);

namespace App\Modules\Payments\Events;

use App\Support\Money\Money;
use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un paiement en ligne est encaissé. Le module qui l'a demandé (purpose) livre ce qui est payé.
 */
final readonly class PaymentSucceeded implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $paymentId,
        public string $publicId,
        public int $branchId,
        public string $purpose,
        public ?string $purposeReference,
        public int $amountMinor,
        public string $currency,
        public string $provider,
        public string $description,
        public string $customerName,
    ) {}

    public function notificationKey(): string
    {
        return 'payments.payment_succeeded';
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
        return [
            'amount' => Money::of($this->amountMinor, $this->currency)->format(app()->getLocale()),
            'description' => $this->description,
            'customer' => $this->customerName,
            'provider' => $this->provider,
            'amount_minor' => $this->amountMinor,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
