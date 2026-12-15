<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;

/**
 * Une offre saisie dans l'assistant. Le code n'est jamais saisi : il est tiré du nom.
 */
final readonly class OfferInput
{
    /**
     * @param  array<string, string>  $name  par langue
     * @param  list<DurationInput>  $durations
     * @param  array<string, string>  $description  accroche, par langue
     * @param  array<string, list<string>>|null  $highlights  points forts par langue, dans l'ordre ; null = inchangés
     */
    public function __construct(
        public array $name,
        public OfferKind $kind,
        public array $durations,
        public array $description = [],
        public bool $allBranchesAccess = false,
        public bool $allowPause = true,
        public bool $isPublic = true,
        public OfferStatus $status = OfferStatus::OnSale,
        /** Réservée aux membres de cette convention (module Clients) ; null = tout le monde. */
        public ?int $conventionId = null,
        public ?array $highlights = null,
    ) {}
}
