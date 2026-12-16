<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

/** Un produit du panier (boisson, complément, accessoire) et sa quantité. */
final readonly class SaleProductInput
{
    public function __construct(
        public string $productPublicId,
        public int $quantity = 1,
    ) {}
}
