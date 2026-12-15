<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un client dont l'accès est bloqué attend à l'accueil, qui appelle le gérant (par défaut).
 */
final readonly class BlockedAtDesk implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'entitlements.blocked_at_desk';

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
