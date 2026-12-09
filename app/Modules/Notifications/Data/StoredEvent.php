<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Data;

use App\Modules\Notifications\Models\StaffNotification;
use App\Support\Notifications\NotifiableEvent;

/**
 * Rejoue l'événement d'une notification déjà reçue (escalade vers le niveau au-dessus).
 */
final readonly class StoredEvent implements NotifiableEvent
{
    public function __construct(private StaffNotification $notification) {}

    public function notificationKey(): string
    {
        return $this->notification->event_key;
    }

    public function notificationBranchId(): ?int
    {
        return $this->notification->branch_id;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return null;
    }

    public function notificationData(): array
    {
        return $this->notification->data;
    }

    public function notificationActionKey(): ?string
    {
        return $this->notification->action_key;
    }
}
