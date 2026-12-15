<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Enums\DurationUnit;

/**
 * Une durée (abonnement, découverte), une taille de carnet (séances + validité) ou le prix
 * unique d'une séance, avec ses prix par succursale.
 */
final readonly class DurationInput
{
    /**
     * @param  array<int, string>  $prices  succursale => montant ; une succursale absente n'est pas
     *                                      touchée, un montant vide retire la durée de la vente là-bas
     */
    public function __construct(
        public ?int $durationValue = null,
        public ?DurationUnit $durationUnit = null,
        public ?int $sessions = null,
        public array $prices = [],
        public ?string $publicId = null,
    ) {}
}
