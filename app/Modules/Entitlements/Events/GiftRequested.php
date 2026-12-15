<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le gérant demande à la direction d'offrir des jours au-delà de sa limite du mois : la direction
 * a un élément « à traiter », qui disparaît dès qu'elle répond (ou que la demande est retirée).
 */
final readonly class GiftRequested implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'entitlements.gift_requested';

    public function __construct(
        public string $requestPublicId,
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

    public function notificationActionKey(): string
    {
        return self::actionKey($this->requestPublicId);
    }

    public static function actionKey(string $requestPublicId): string
    {
        return 'gift_request:'.$requestPublicId;
    }
}
