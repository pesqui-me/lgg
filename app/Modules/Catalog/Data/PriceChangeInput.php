<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

/**
 * Un changement de prix décidé par la direction : où, combien pour chaque durée, et quand.
 */
final readonly class PriceChangeInput
{
    /**
     * @param  list<int>  $branchIds  succursales concernées
     * @param  array<string, string>  $prices  identifiant public de la durée => nouveau montant
     * @param  string|null  $from  jour (AAAA-MM-JJ) où le prix s'applique ; null = tout de suite
     */
    public function __construct(
        public array $branchIds,
        public array $prices,
        public ?string $from = null,
    ) {}
}
