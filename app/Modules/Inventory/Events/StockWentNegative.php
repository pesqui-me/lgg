<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le stock d'un produit est sous zéro : la vente n'a pas été bloquée, mais une réception a
 * sans doute été oubliée. Le gérant vérifie.
 */
final readonly class StockWentNegative implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'inventory.stock_negative';

    public function __construct(
        public int $branchId,
        public string $branch,
        public string $product,
        public int $stock,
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
        return ['branch' => $this->branch, 'product' => $this->product, 'stock' => $this->stock, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
