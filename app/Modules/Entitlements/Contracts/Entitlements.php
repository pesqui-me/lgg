<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Contracts;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use Carbon\CarbonImmutable;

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

    /**
     * Le dernier jour qu'aurait un droit commencé ce jour-là, sans pause (pour l'annoncer avant de
     * vendre) ; null = sans date de fin (carnet sans durée).
     */
    public function lastDay(CarbonImmutable $startsOn, OfferKind $kind, ?int $value, ?DurationUnit $unit): ?CarbonImmutable;

    /**
     * Jusqu'à combien de jours à l'avance une prévente peut commencer dans cette succursale (au-delà,
     * seul le début « à la suite » de ce que le client a déjà payé est accepté).
     */
    public function presaleDays(int $branchId): int;
}
