<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Sales\Enums\CashOutCategory;
use App\Support\I18n\TranslatableText;

/**
 * Une sortie de caisse demandée : montant, catégorie, motif, photo du justificatif (contenu brut)
 * et, au-delà du seuil, le gérant qui l'accorde (son code a déjà été vérifié). Une catégorie ajoutée
 * par la direction est notée « Autre » avec son nom (categoryLabel).
 */
final readonly class CashOutInput
{
    public function __construct(
        public int $amountMinor,
        public CashOutCategory $category,
        public string $reason,
        public ?string $photo = null,
        public ?int $approvedBy = null,
        public ?TranslatableText $categoryLabel = null,
    ) {}
}
