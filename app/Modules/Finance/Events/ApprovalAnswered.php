<?php

declare(strict_types=1);

namespace App\Modules\Finance\Events;

use App\Support\Notifications\NotifiableEvent;
use App\Support\Notifications\ResolvesActionItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * La réponse à une dépense qui attendait un accord : celui qui l'a saisie est prévenu (accordée : il
 * peut payer ; refusée : à régulariser), et l'élément « à traiter » se ferme pour les autres.
 */
final readonly class ApprovalAnswered implements NotifiableEvent, ResolvesActionItem, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string GRANTED = 'finance.approval_granted';

    public const string REFUSED = 'finance.approval_refused';

    public function __construct(
        public string $subject,
        public string $publicId,
        public bool $granted,
        public bool $before,
        public int $branchId,
        public ?int $askedBy,
        public string $by,
        public string $what,
        public string $amount,
        public string $link,
    ) {}

    public function notificationKey(): string
    {
        return $this->granted ? self::GRANTED : self::REFUSED;
    }

    public function notificationBranchId(): int
    {
        return $this->branchId;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return $this->askedBy;
    }

    public function notificationData(): array
    {
        return ['by' => $this->by, 'what' => $this->what, 'amount' => $this->amount, 'before' => $this->before ? 1 : 0, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }

    public function resolvedActionKey(): string
    {
        return ApprovalAsked::actionKey($this->subject, $this->publicId);
    }
}
