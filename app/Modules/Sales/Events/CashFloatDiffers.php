<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une caisse a été ouverte avec un fond différent de celui laissé à la fermeture précédente : le gérant le voit.
 */
final readonly class CashFloatDiffers implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.cash_float_differs';

    public function __construct(
        public int $branchId,
        public string $staff,
        public string $float,
        public string $proposed,
        public int $gapMinor,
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
            'float' => $this->float,
            'proposed' => $this->proposed,
            'gap_minor' => $this->gapMinor,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
