<?php

declare(strict_types=1);

namespace App\Modules\Finance\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une dépense attend un accord : demandée avant de payer, ou payée et à valider. Le gérant de la salle
 * ou la direction est prévenu, selon le palier ; l'élément reste « à traiter » jusqu'à la réponse.
 */
final readonly class ApprovalAsked implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string DIRECTION = 'finance.approval_asked';

    public const string MANAGER = 'finance.approval_asked_manager';

    public function __construct(
        public string $subject,
        public string $publicId,
        public bool $direction,
        public bool $before,
        public int $branchId,
        public ?int $askedBy,
        public string $by,
        public string $what,
        public string $amount,
        public int $amountMinor,
        public string $link,
    ) {}

    public static function actionKey(string $subject, string $publicId): string
    {
        return 'finance.approval:'.$subject.':'.$publicId;
    }

    public function notificationKey(): string
    {
        return $this->direction ? self::DIRECTION : self::MANAGER;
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
        return [
            'by' => $this->by,
            'what' => $this->what,
            'amount' => $this->amount,
            'amount_minor' => $this->amountMinor,
            'before' => $this->before ? 1 : 0,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): string
    {
        return self::actionKey($this->subject, $this->publicId);
    }
}
