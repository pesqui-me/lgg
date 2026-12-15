<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

/**
 * Ce que la caisse donne pour faire un pro-forma : le ticket tel qu'il serait encaissé (sans
 * paiement), le pourcentage de remise choisi et, pour chaque offre, si elle commence « à la suite ».
 * C'est aussi ce qui revient dans le ticket avec « Transformer en vente ».
 */
final readonly class NewQuote
{
    /**
     * @param  list<bool>  $follow  une valeur par ligne de $sale->lines
     */
    public function __construct(
        public NewSale $sale,
        public int $discountPercent = 0,
        public array $follow = [],
    ) {}
}
