<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Models\RenewalResponse;
use Carbon\CarbonImmutable;

/**
 * Un client à relancer sur Relances : son droit qui finit (abonnement) ou presque fini (carnet),
 * et la réponse notée qui revient aujourd'hui (« à rappeler ce jour », « avait dit cette
 * semaine »), s'il y en a une.
 */
final readonly class FollowUp
{
    public function __construct(
        public int $entitlementId,
        public string $publicId,
        public int $personId,
        public string $offerName,
        public string $offerCode,
        public OfferKind $kind,
        /** Dernier jour valable ; null pour un carnet sans date de fin. */
        public ?CarbonImmutable $endsOn,
        /** Jours avant la fin (négatif = fini) ; null sans date de fin. */
        public ?int $daysLeft,
        /** Séances restantes d'un carnet ; null pour un abonnement. */
        public ?int $sessionsLeft = null,
        /** La réponse notée dont le jour est venu. */
        public ?RenewalResponse $due = null,
    ) {}
}
