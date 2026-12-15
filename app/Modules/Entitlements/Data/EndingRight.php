<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use App\Modules\Catalog\Enums\OfferKind;
use Carbon\CarbonImmutable;

/**
 * Un droit qui finit (ou vient de finir), et s'il a déjà été renouvelé : un autre droit du même
 * client va plus loin.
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
        public OfferKind $kind = OfferKind::Membership,
        public bool $renewed = false,
        public string $publicId = '',
    ) {}
}
