<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le gérant a offert des jours dans sa limite du mois : la direction le sait, avec le motif et
 * qui l'a fait (par défaut). La précision libre n'est pas dans le message.
 */
final readonly class DaysGifted implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'entitlements.days_gifted';

    public function __construct(
        public int $branchId,
        public string $client,
        public string $offer,
        public int $days,
        public string $reason,
        public string $by,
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
        return ['client' => $this->client, 'offer' => $this->offer, 'days' => $this->days, 'reason' => $this->reason, 'by' => $this->by, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
