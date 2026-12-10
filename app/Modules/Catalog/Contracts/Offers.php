<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Data\OfferSummary;

/**
 * Ce que les autres modules (site public, ventes) ont le droit de savoir du catalogue.
 */
interface Offers
{
    /**
     * Offres publiques en vente dans la succursale, dans l'ordre d'affichage.
     *
     * @return list<OfferSummary>
     */
    public function publicForBranch(int $branchId, ?string $locale = null): array;

    /**
     * Toutes les offres en vente dans la succursale, y compris celles masquées du site
     * (vente au comptoir), dans l'ordre d'affichage.
     *
     * @return list<OfferSummary>
     */
    public function forBranch(int $branchId, ?string $locale = null): array;

    /** L'offre en vente dans cette succursale, ou null si elle n'y est pas vendue. */
    public function find(string $publicId, int $branchId, ?string $locale = null): ?OfferSummary;
}
