<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Data\OfferSummary;

/**
 * Ce que les autres modules (site public, ventes, droits d'accès) ont le droit de savoir du
 * catalogue. Chaque résumé est une durée vendable (« Illimité · 3 mois ») avec son prix.
 */
interface Offers
{
    /**
     * Durées en vente sur le site dans la succursale, dans l'ordre d'affichage.
     *
     * @return list<OfferSummary>
     */
    public function publicForBranch(int $branchId, ?string $locale = null): array;

    /**
     * Toutes les durées en vente dans la succursale, y compris celles vendues seulement au
     * comptoir, dans l'ordre d'affichage. Les brouillons et les offres archivées n'y sont pas.
     *
     * @return list<OfferSummary>
     */
    public function forBranch(int $branchId, ?string $locale = null): array;

    /** La durée en vente dans cette succursale, ou null si elle n'y est pas vendue. */
    public function find(string $publicId, int $branchId, ?string $locale = null): ?OfferSummary;

    /** La durée de ce code (ILLIMITE-3M), si elle est en vente dans cette succursale. */
    public function findByCode(string $code, int $branchId, ?string $locale = null): ?OfferSummary;
}
