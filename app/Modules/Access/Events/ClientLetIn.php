<?php

declare(strict_types=1);

namespace App\Modules\Access\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** L'accueil a laissé entrer un client sans droit d'accès : le gérant le sait, avec le motif. */
final readonly class ClientLetIn implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'access.let_in';

    public function __construct(
        public int $branchId,
        public string $branch,
        public string $client,
        public string $why,
        public string $motive,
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
        return ['branch' => $this->branch, 'client' => $this->client, 'why' => $this->why, 'motive' => $this->motive, 'by' => $this->by, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
