<?php

declare(strict_types=1);

namespace App\Modules\Finance\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * De l'argent est gardé « en main » depuis plus longtemps que le délai de la salle : la direction et
 * la personne qui le garde sont prévenues, une fois par jour.
 */
final readonly class CashHeldLong implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'finance.cash_held';

    public function __construct(
        public int $branchId,
        public int $holderId,
        public string $holder,
        public string $amount,
        public int $amountMinor,
        public int $days,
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

    public function notificationSubjectStaffId(): int
    {
        return $this->holderId;
    }

    public function notificationData(): array
    {
        return [
            'holder' => $this->holder,
            'amount' => $this->amount,
            'amount_minor' => $this->amountMinor,
            'days' => $this->days,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
