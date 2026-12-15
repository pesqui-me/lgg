<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * L'accès d'un client vient d'être bloqué : la direction le sait (par défaut), avec le motif et
 * qui l'a fait.
 */
final readonly class AccessBlocked implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'entitlements.access_blocked';

    public function __construct(
        public int $branchId,
        public string $client,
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
        return ['client' => $this->client, 'reason' => $this->reason, 'by' => $this->by, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
