<?php

declare(strict_types=1);

namespace App\Modules\Site\Data;

/**
 * Ce que la page publique d'un club ajoute à sa fiche : repère, liens vers la carte, affluence.
 */
final readonly class ClubPage
{
    public function __construct(
        public int $branchId,
        public string $landmark,
        public ?string $latitude,
        public ?string $longitude,
        public bool $showCrowd,
        public ?string $directionsUrl,
    ) {}

    public function hasPosition(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
