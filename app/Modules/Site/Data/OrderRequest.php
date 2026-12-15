<?php

declare(strict_types=1);

namespace App\Modules\Site\Data;

/**
 * Ce que le client saisit pour acheter une offre sur le site.
 */
final readonly class OrderRequest
{
    public function __construct(
        public string $branchCode,
        public string $offerPublicId,
        public string $name,
        public string $email,
        public string $phone,
        public string $locale,
        /** Code promo donné sur le site (« NOEL26 »). */
        public ?string $promoCode = null,
        /** Le contact est déjà client : pas de promotion « nouveaux clients ». */
        public bool $returning = false,
    ) {}
}
