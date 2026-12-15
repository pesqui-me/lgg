<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * La direction a transféré un abonnement : la salle qui le reçoit le sait (accueil et gérant, par
 * défaut), pour accueillir le client qui arrive avec ses dates. La précision libre n'est pas dans
 * le message.
 */
final readonly class EntitlementTransferred implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'entitlements.transferred';

    public function __construct(
        /** La salle qui reçoit l'abonnement. */
        public int $branchId,
        public string $client,
        public string $offer,
        /** « du 15 déc. au 31 déc. », ou les séances d'un carnet. */
        public string $what,
        /** « Reçu de Koffi Mensah (Calavi) », ou « Vient de Calavi ». */
        public string $origin,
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
        return ['client' => $this->client, 'offer' => $this->offer, 'what' => $this->what, 'origin' => $this->origin, 'reason' => $this->reason, 'by' => $this->by, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
