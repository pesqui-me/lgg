<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

use App\Modules\Inventory\Enums\ProductCategory;

/** Ce que la direction saisit sur la fiche d'un produit. Le code, lui, est généré. */
final readonly class ProductInput
{
    public function __construct(
        /** Nom dans la langue principale de l'installation. */
        public string $name,
        public ProductCategory $category,
        /** Prix de vente tel que saisi (« 1 000 »). */
        public string $price,
        public int $threshold = 0,
        /** Code-barres imprimé sur le produit, s'il en a un (saisi ou scanné). */
        public ?string $barcode = null,
    ) {}
}
