<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * La direction a noté une fermeture exceptionnelle : l'accueil et le gérant le savent (par
 * défaut), pour répondre aux clients qui demandent leur nouvelle date de fin.
 */
final readonly class BranchClosed implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'entitlements.branch_closed';

    public function __construct(
        public int $branchId,
        public string $dates,
        public string $reason,
        public string $effect,
        public string $by,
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
        return ['dates' => $this->dates, 'reason' => $this->reason, 'effect' => $this->effect, 'by' => $this->by];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
