<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un client demande une pause depuis son téléphone : l'accueil et le gérant de la succursale
 * ont un élément « à traiter », qui disparaît dès que l'un d'eux répond (ou que le client retire
 * sa demande). Le motif n'est pas dans le message : c'est une donnée de santé possible.
 */
final readonly class PauseRequested implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $requestPublicId,
        public int $branchId,
        public string $client,
        public string $offer,
        public string $from,
        public int $days,
        public string $link,
    ) {}

    public function notificationKey(): string
    {
        return 'entitlements.pause_requested';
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
        return ['client' => $this->client, 'offer' => $this->offer, 'from' => $this->from, 'days' => $this->days, 'link' => $this->link];
    }

    public function notificationActionKey(): string
    {
        return self::actionKey($this->requestPublicId);
    }

    public static function actionKey(string $requestPublicId): string
    {
        return 'pause_request:'.$requestPublicId;
    }
}
