<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

use App\Support\Money\Money;

/**
 * Un produit en vente, vu de la caisse : son prix, son stock dans la salle et ce qui s'en est
 * vendu sur 30 jours (les plus vendus s'affichent d'abord).
 */
final readonly class SellableProduct
{
    public function __construct(
        public string $publicId,
        public string $code,
        public ?string $barcode,
        public string $name,
        /** boissons, compléments, accessoires, autres (valeur de ProductCategory). */
        public string $category,
        public string $categoryLabel,
        public string $icon,
        public ?string $photoUrl,
        public Money $price,
        public int $stock,
        /** 0 = pas d'alerte. */
        public int $threshold,
        public int $soldRecently,
    ) {}

    /** Le stock après avoir vendu cette quantité passe sous le seuil (ou sous zéro). */
    public function lowAfter(int $quantity): bool
    {
        $after = $this->stock - $quantity;

        return $after < 0 || ($this->threshold > 0 && $after <= $this->threshold);
    }
}
