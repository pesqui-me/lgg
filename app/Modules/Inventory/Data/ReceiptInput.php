<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

/** Une réception de marchandise dans une salle. */
final readonly class ReceiptInput
{
    public function __construct(
        public int $branchId,
        public string $productId,
        public int $quantity,
        /** Coût d'achat à l'unité tel que saisi (« 620 »). */
        public string $unitCost,
        public ?string $supplier = null,
        public ?int $by = null,
    ) {}
}
