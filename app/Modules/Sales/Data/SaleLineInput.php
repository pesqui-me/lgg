<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use Carbon\CarbonImmutable;

/**
 * Une offre à vendre et la date de début du droit (dans le futur = prévente).
 */
final readonly class SaleLineInput
{
    public function __construct(
        public string $offerPublicId,
        public CarbonImmutable $startsOn,
    ) {}
}
