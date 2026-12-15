<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Support\Money\Money;

/**
 * Ce qui s'est passé dans une caisse depuis son ouverture. L'attendu dans le tiroir n'est montré à
 * la personne qui ferme qu'après son comptage.
 */
final readonly class CashSummary
{
    /**
     * @param  array<string, array{amount: Money, count: int}>  $others  les moyens hors espèces (pointés à la fermeture)
     */
    public function __construct(
        public Money $float,
        public Money $cashIn,
        public Money $cashBack,
        public Money $outs,
        public int $sales,
        public int $cashSales,
        public int $outCount,
        public int $refundCount,
        public array $others,
    ) {}

    /** Fond + espèces reçues − espèces rendues − sorties. */
    public function expected(): Money
    {
        return $this->float->plus($this->cashIn)->minus($this->cashBack)->minus($this->outs);
    }
}
