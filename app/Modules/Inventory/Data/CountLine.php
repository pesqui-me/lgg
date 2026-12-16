<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

use App\Modules\Inventory\Enums\CountReason;

/** Un produit compté à l'inventaire. Le motif n'est demandé que s'il y a un écart. */
final readonly class CountLine
{
    public function __construct(
        public string $productId,
        public int $counted,
        public ?CountReason $reason = null,
    ) {}
}
