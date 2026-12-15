<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Un droit d'accès vient d'être ouvert (vente au comptoir, commande en ligne). Le catalogue
 * y lit la première vente d'une offre pour figer son code.
 */
final readonly class EntitlementGranted implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $entitlementId,
        public int $personId,
        public int $branchId,
        /** Identifiant public de la durée d'offre vendue. */
        public string $offerPublicId,
        public string $offerCode,
    ) {}
}
