<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Support\Money\Money;

/**
 * Ce qui se vend dans une succursale, tel que les autres modules le voient : une durée
 * d'offre (« Illimité · 3 mois »), son code (ILLIMITE-3M) et son prix.
 */
final readonly class OfferSummary
{
    public function __construct(
        /** Identifiant public de la durée vendue. */
        public string $publicId,
        public string $code,
        /** Libellé complet : nom de l'offre et durée (« Illimité · 3 mois »). */
        public string $name,
        public string $description,
        public OfferKind $kind,
        public ?int $durationValue,
        public ?DurationUnit $durationUnit,
        public ?int $sessions,
        public bool $allBranchesAccess,
        public int $branchId,
        public Money $price,
        public string $offerPublicId = '',
        /** Nom de l'offre seul (« Illimité »). */
        public string $offerName = '',
        /** Durée seule (« 3 mois », « 10 séances ») ; vide pour une séance. */
        public string $durationLabel = '',
        /** L'offre permet la pause (abonnements). */
        public bool $allowPause = false,
        /** Nouveau prix programmé, à annoncer à la caisse et sur le site. */
        public ?Money $nextPrice = null,
        /** Jour (AAAA-MM-JJ, succursale) où il s'applique. */
        public ?string $nextFrom = null,
        /** Réservée aux membres de cette convention (module Clients) : jamais sur le site. */
        public ?int $conventionId = null,
        /** @var list<string> Points forts de l'offre, dans l'ordre choisi (vitrine). */
        public array $highlights = [],
    ) {}
}
