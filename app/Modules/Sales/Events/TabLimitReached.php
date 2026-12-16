<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * L'accueil n'a pas pu mettre un produit sur l'ardoise d'un client : le plafond serait dépassé.
 * Le gérant le voit (par défaut), au plus une fois par jour et par ardoise.
 */
final readonly class TabLimitReached implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'sales.tab_limit_reached';

    public function __construct(
        public int $branchId,
        public string $client,
        public string $due,
        public string $limit,
        public string $amount,
        public int $dueMinor,
        public string $link,
        public ?int $by,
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
        return $this->by;
    }

    public function notificationData(): array
    {
        return [
            'client' => $this->client,
            'due' => $this->due,
            'limit' => $this->limit,
            'amount' => $this->amount,
            'due_minor' => $this->dueMinor,
            'link' => $this->link,
        ];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
