<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Contracts;

use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;

/**
 * Ce que les autres modules (ventes, site) peuvent faire des droits d'accès.
 */
interface Entitlements
{
    /**
     * Ouvre un droit et renvoie son identifiant.
     *
     * @throws EntitlementRefused
     */
    public function grant(GrantInput $input, ?int $by = null): int;

    /** Annule un droit (sans effet s'il l'est déjà). */
    public function cancel(int $entitlementId, string $reason, ?int $by = null): void;
}
