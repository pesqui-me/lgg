<?php

declare(strict_types=1);

namespace App\Modules\Access\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Au retour du réseau, des entrées vérifiées hors ligne par le poste d'accueil ne passent plus :
 * le client a été bloqué ou son droit a changé entre-temps. Le gérant les regarde ; rien n'est
 * annulé, le client est déjà en salle.
 */
final readonly class OfflineChecks implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'access.offline_check';

    public function __construct(
        public int $branchId,
        public string $branch,
        public int $count,
        public string $clients,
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
        return ['branch' => $this->branch, 'count' => (string) $this->count, 'clients' => $this->clients, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
