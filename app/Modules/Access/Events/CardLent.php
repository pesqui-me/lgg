<?php

declare(strict_types=1);

namespace App\Modules\Access\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une même carte est passée dans deux salles en peu de temps, ou alors que le client était encore
 * dans l'autre : carte prêtée ? Le gérant de la salle le sait ; l'entrée n'est pas bloquée.
 */
final readonly class CardLent implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'access.lent_card';

    public function __construct(
        public int $branchId,
        public string $branch,
        public string $client,
        public string $other,
        public string $minutes,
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
        return ['branch' => $this->branch, 'client' => $this->client, 'other' => $this->other, 'minutes' => $this->minutes, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
