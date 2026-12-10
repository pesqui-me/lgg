<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Events;

use App\Support\Money\Money;
use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le prix d'une offre a été fixé ou changé dans une succursale.
 */
final readonly class OfferPriceChanged implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $branchId,
        public string $code,
        public string $name,
        public ?int $previousMinor,
        public int $amountMinor,
        public string $currency,
        public ?int $changedBy,
    ) {}

    public function notificationKey(): string
    {
        return 'catalog.price_changed';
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
        $locale = app()->getLocale();

        return [
            'code' => $this->code,
            'name' => $this->name,
            'price' => Money::of($this->amountMinor, $this->currency)->format($locale),
            'previous' => $this->previousMinor === null ? '—' : Money::of($this->previousMinor, $this->currency)->format($locale),
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
