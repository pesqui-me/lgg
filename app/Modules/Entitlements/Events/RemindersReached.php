<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Modules\Entitlements\Enums\ReminderKind;
use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Des clients d'une succursale atteignent un moment de relance (fin dans 7 jours, carnet presque
 * fini…). Un seul événement par passage et par moment : l'équipe reçoit la liste, pas un message
 * par client. Les règles de notification décident qui est prévenu.
 */
final readonly class RemindersReached implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public ReminderKind $kind,
        public int $branchId,
        public int $count,
        /** Quelques noms, pour l'aperçu. */
        public string $clients,
        public string $link,
    ) {}

    public function notificationKey(): string
    {
        return $this->kind->eventKey();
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
        return ['count' => $this->count, 'clients' => $this->clients, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
