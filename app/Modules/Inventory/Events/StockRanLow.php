<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Un produit est passé sous son seuil dans une salle : le gérant pense à commander. */
final readonly class StockRanLow implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'inventory.stock_low';

    public function __construct(
        public int $branchId,
        public string $branch,
        public string $product,
        public int $stock,
        public int $threshold,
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
        return ['branch' => $this->branch, 'product' => $this->product, 'stock' => $this->stock, 'threshold' => $this->threshold, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
