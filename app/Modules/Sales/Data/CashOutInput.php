<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Sales\Enums\CashOutCategory;

/**
 * Une sortie de caisse demandée : montant, catégorie, motif, photo du justificatif (contenu brut)
 * et, au-delà du seuil, le gérant qui l'accorde (son code a déjà été vérifié).
 */
final readonly class CashOutInput
{
    public function __construct(
        public int $amountMinor,
        public CashOutCategory $category,
        public string $reason,
        public ?string $photo = null,
        public ?int $approvedBy = null,
    ) {}
}
