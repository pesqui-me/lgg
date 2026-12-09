<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Support\Notifications\NotifiableEvent;

/**
 * Événement fictif pour tester le moteur de notifications (ex. une dépense à valider).
 */
final readonly class DemoNotifiableEvent implements NotifiableEvent
{
    public function __construct(
        public ?int $branchId,
        public int $amount = 10_000,
        public ?string $actionKey = null,
        public ?int $subjectStaffId = null,
    ) {}

    public function notificationKey(): string
    {
        return 'demo.expense_submitted';
    }

    public function notificationBranchId(): ?int
    {
        return $this->branchId;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return $this->subjectStaffId;
    }

    public function notificationData(): array
    {
        return ['amount_minor' => $this->amount, 'label' => 'Dépense démo'];
    }

    public function notificationActionKey(): ?string
    {
        return $this->actionKey;
    }
}
