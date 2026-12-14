<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use Carbon\CarbonImmutable;

/**
 * Un droit qui finit (ou vient de finir) sans qu'un autre ait déjà pris le relais.
 */
final readonly class EndingRight
{
    public function __construct(
        public int $entitlementId,
        public int $personId,
        public string $offerName,
        public CarbonImmutable $endsOn,
        /** Jours avant la fin : 0 = dernier jour aujourd'hui, négatif = déjà fini. */
        public int $daysLeft,
        public string $offerCode = '',
    ) {}
}
