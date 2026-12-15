<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Enums\RateAudience;

/**
 * Un tarif réservé tel que la direction le saisit : à qui il s'adresse et son prix par durée.
 */
final readonly class RateInput
{
    /**
     * @param  array<string, string>  $name  langue => nom d'un tarif sur pièce (« Étudiants »)
     * @param  array<string, string>  $prices  identifiant public de la durée => montant (vide = pas de tarif)
     */
    public function __construct(
        public RateAudience $audience,
        public ?int $conventionId = null,
        public ?string $proofKind = null,
        public array $name = [],
        public array $prices = [],
        /** Le tarif modifié ; null pour en ajouter un. */
        public ?string $publicId = null,
    ) {}
}
