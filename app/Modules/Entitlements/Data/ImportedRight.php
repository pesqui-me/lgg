<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use App\Modules\Catalog\Data\OfferSummary;
use Carbon\CarbonImmutable;

/**
 * Un abonnement repris d'un autre logiciel, tel que l'ancien logiciel le connaît : sa fin tient
 * déjà compte de la pause (nogymv2 recule la fin dès la mise en pause).
 */
final readonly class ImportedRight
{
    public function __construct(
        public int $personId,
        public int $branchId,
        public OfferSummary $offer,
        public string $label,
        public CarbonImmutable $startsOn,
        public ?CarbonImmutable $endsOn,
        public ?int $sessions = null,
        public ?CarbonImmutable $pauseFrom = null,
        public ?CarbonImmutable $pauseTo = null,
        public string $pauseReason = '',
        public ?string $sourceRef = null,
    ) {}
}
