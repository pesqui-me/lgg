<?php

declare(strict_types=1);

namespace App\Modules\Finance\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une échéance approche (ou est passée) et n'est ni payée, ni demandée, ni sautée : le gérant de la
 * salle et la direction sont prévenus, une fois par échéance. L'élément « à traiter » se ferme quand on
 * la paie ou la saute.
 */
final readonly class BillDue implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'finance.bill_due';

    public function __construct(
        public string $key,
        public int $branchId,
        public string $what,
        public string $amount,
        public int $amountMinor,
        public string $due,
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

    public function notificationSubjectStaffId(): ?int
    {
        return null;
    }

    public function notificationData(): array
    {
        return ['what' => $this->what, 'amount' => $this->amount, 'amount_minor' => $this->amountMinor, 'due' => $this->due, 'link' => $this->link];
    }

    public function notificationActionKey(): string
    {
        return ApprovalAsked::actionKey('bill', $this->key);
    }
}
