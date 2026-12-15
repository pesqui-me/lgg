<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Data\PriceQuote;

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

    /** La durée si elle est en vente sur le site dans cette succursale, sinon null. */
    public function findPublic(string $publicId, int $branchId, ?string $locale = null): ?OfferSummary;

    /**
     * Toutes les durées en vente dans la succursale, y compris celles vendues seulement au
     * comptoir ou réservées à une convention, dans l'ordre d'affichage, au prix public. Les
     * brouillons et les offres archivées n'y sont pas.
     *
     * @return list<OfferSummary>
     */
    public function forBranch(int $branchId, ?string $locale = null): array;

    /** La durée en vente dans cette succursale, ou null si elle n'y est pas vendue. */
    public function find(string $publicId, int $branchId, ?string $locale = null): ?OfferSummary;

    /** La durée de ce code (ILLIMITE-3M), si elle est en vente dans cette succursale. */
    public function findByCode(string $code, int $branchId, ?string $locale = null): ?OfferSummary;

    /**
     * Les durées que ce client peut acheter au comptoir dans la succursale, chacune au plus bas des
     * prix auxquels il a droit (prix public ou tarif réservé). Sans client, celles de tout le monde
     * au prix public.
     *
     * @return list<PriceQuote>
     */
    public function quotesFor(int $branchId, ?int $personId, ?string $locale = null): array;

    /**
     * Le prix que ce client paie pour cette durée dans la succursale, ou null si elle ne lui est
     * pas vendue (pas en vente ici, ou réservée à une convention dont il n'est pas membre).
     */
    public function quote(string $publicId, int $branchId, ?int $personId, ?string $locale = null): ?PriceQuote;
}
