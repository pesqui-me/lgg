<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use Carbon\CarbonImmutable;

/**
 * Une ligne de vente vue pour un retour : ce qui a été vendu, ce qui est déjà rendu, et ce que la
 * ligne vaut une fois la remise (et l'avoir d'un changement de formule) repris.
 */
final readonly class ReturnableLine
{
    public function __construct(
        public int $id,
        public string $label,
        public int $quantity,
        public int $returned,
        /** La valeur de la ligne entière, remise déduite. */
        public int $netMinor,
        /** Ce qui en a déjà été rendu. */
        public int $returnedMinor,
        public int $unitPriceMinor,
        public bool $product,
        public bool $offer,
        public bool $fee,
        public ?CarbonImmutable $startsOn,
        public ?int $entitlementId,
        public ?string $productRef,
    ) {}

    /** Ce qu'il reste à rendre. */
    public function left(): int
    {
        return $this->quantity - $this->returned;
    }

    public function isDone(): bool
    {
        return $this->left() <= 0;
    }
}
