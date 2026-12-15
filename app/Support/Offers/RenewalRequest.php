<?php

declare(strict_types=1);

namespace App\Support\Offers;

/**
 * Ce que le client choisit pour renouveler : la durée reprise, dans la succursale de son abonnement.
 */
final readonly class RenewalRequest
{
    public function __construct(
        public int $personId,
        public int $branchId,
        /** Code de la durée de l'abonnement renouvelé (figé sur son droit) : désigne l'offre. */
        public string $currentCode,
        /** Identifiant public de la durée choisie, de la même offre. */
        public string $durationPublicId,
        /** Page où revient le client après le paiement ; la commande y est ajoutée (OnlineRenewals::RETURN_PARAM). */
        public string $returnUrl,
        public string $locale,
    ) {}
}
