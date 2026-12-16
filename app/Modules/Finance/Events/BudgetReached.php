<?php

declare(strict_types=1);

namespace App\Modules\Finance\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le budget d'une catégorie atteint le seuil de la salle (80 % par défaut) ou est dépassé : le gérant de
 * la salle et la direction sont prévenus, une fois par seuil. Rien n'est bloqué.
 */
final readonly class BudgetReached implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'finance.budget_reached';

    public const string KEY_OVER = 'finance.budget_over';

    public function __construct(
        public bool $over,
        public int $branchId,
        public string $what,
        public int $percent,
        public string $spent,
        public string $budget,
        public int $spentMinor,
        public string $link,
    ) {}

    public function notificationKey(): string
    {
        return $this->over ? self::KEY_OVER : self::KEY;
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
        return ['what' => $this->what, 'pct' => $this->percent, 'spent' => $this->spent, 'budget' => $this->budget, 'spent_minor' => $this->spentMinor, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
