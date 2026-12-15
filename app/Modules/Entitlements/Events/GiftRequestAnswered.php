<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** La direction a accordé (ou refusé) les jours demandés : le gérant qui a demandé le sait. */
final readonly class GiftRequestAnswered implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string ACCEPTED = 'entitlements.gift_accepted';

    public const string REFUSED = 'entitlements.gift_refused';

    public function __construct(
        public bool $accepted,
        public int $branchId,
        public int $requestedBy,
        public string $client,
        public string $offer,
        public int $days,
        public string $link,
    ) {}

    public function notificationKey(): string
    {
        return $this->accepted ? self::ACCEPTED : self::REFUSED;
    }

    public function notificationBranchId(): int
    {
        return $this->branchId;
    }

    public function notificationSubjectStaffId(): int
    {
        return $this->requestedBy;
    }

    public function notificationData(): array
    {
        return ['client' => $this->client, 'offer' => $this->offer, 'days' => $this->days, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
