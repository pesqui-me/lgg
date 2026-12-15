<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;

/**
 * Ce que l'on rend d'une vente : les quantités par ligne, le motif, par où l'argent sort et, à
 * l'accueil, le gérant qui a tapé son code.
 */
final readonly class RefundRequest
{
    /**
     * @param  array<int, int>  $quantities  ligne de vente → quantité rendue
     * @param  list<int>  $damaged  lignes de produits abîmés : ils ne reviennent pas dans le stock
     */
    public function __construct(
        public array $quantities,
        public RefundReason $reason,
        public string $reasonText = '',
        public ?PaymentMethod $method = null,
        public string $reference = '',
        public array $damaged = [],
        public ?int $approvedBy = null,
    ) {}
}
