<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;

/**
 * Une promotion telle que la direction la saisit.
 */
final readonly class PromotionInput
{
    /**
     * @param  array<string, string>  $name  langue => nom montré au client (« Promo de Noël »)
     * @param  list<string>  $durations  identifiants publics des durées visées
     * @param  string  $value  « 20 » (%) ou « 5 000 » (montant), tel que saisi
     * @param  list<int>  $branchIds  succursales où elle s'applique
     */
    public function __construct(
        public array $name,
        public array $durations,
        public PromotionDiscount $discount,
        public string $value,
        public string $startsOn,
        public string $endsOn,
        public PromotionAudience $audience = PromotionAudience::All,
        public array $branchIds = [],
        public bool $atDesk = true,
        public bool $onSite = true,
        public ?string $code = null,
        public ?int $maxUses = null,
        /** Offre aussi les frais d'inscription au nouveau client qui en profite. */
        public bool $waivesFee = false,
    ) {}
}
