<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Str;

/** Remet en vente un produit archivé, sauf si un autre produit en vente a pris son nom entre-temps. */
final readonly class RestoreProduct
{
    public function handle(Product $product): void
    {
        $name = mb_strtolower(Str::squish($product->name->in()));
        foreach (Product::query()->get(['id', 'name']) as $other) {
            if (mb_strtolower(Str::squish($other->name->in())) === $name) {
                throw StockRefused::because('name_taken', 'name', ['name' => $product->name->in()]);
            }
        }
        $product->restore();
    }
}
