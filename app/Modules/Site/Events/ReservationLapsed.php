<?php

declare(strict_types=1);

namespace App\Modules\Site\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le délai d'une réservation est passé sans que le client vienne payer : le gérant le sait,
 * une fois, pour le rappeler. Rien n'est annulé : le client peut encore venir.
 */
final readonly class ReservationLapsed implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'site.reservation_lapsed';

    public function __construct(
        public int $branchId,
        public string $branch,
        public string $client,
        public string $offer,
        public string $code,
        public string $until,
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
        return ['branch' => $this->branch, 'client' => $this->client, 'offer' => $this->offer, 'code' => $this->code, 'until' => $this->until];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
