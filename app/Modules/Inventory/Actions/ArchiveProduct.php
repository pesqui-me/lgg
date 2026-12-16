<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Models\Product;

/**
 * Retire un produit de la vente (direction). Son code, son historique et son stock restent :
 * on le remet en vente d'un geste (RestoreProduct).
 */
final readonly class ArchiveProduct
{
    public function handle(Product $product): void
    {
        $product->delete();
    }
}
