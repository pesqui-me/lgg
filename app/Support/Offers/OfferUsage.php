<?php

declare(strict_types=1);

namespace App\Support\Offers;

/**
 * Qui tient une offre : clients avec un droit valable aujourd'hui, nouveaux du mois, et part de
 * ceux qui reprennent un droit quand le leur finit.
 */
final readonly class OfferUsage
{
    public function __construct(
        /** Clients avec un droit valable aujourd'hui (actif ou en pause). */
        public int $active = 0,
        /** Droits commencés depuis le 1ᵉʳ du mois. */
        public int $newThisMonth = 0,
        /** Part (en %) des droits finis sur la période qui ont été suivis d'un autre ; null sans recul. */
        public ?int $renewRate = null,
    ) {}
}
