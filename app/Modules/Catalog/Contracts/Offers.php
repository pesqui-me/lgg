<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Data\OfferAccess;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\RegistrationFee;
use App\Modules\Catalog\Exceptions\InvalidOffer;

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
     * prix auxquels il a droit (prix public, promotion en cours ou tarif réservé ; un code promo
     * donné en ouvre une de plus). Sans client, celles de tout le monde.
     *
     * @return list<PriceQuote>
     */
    public function quotesFor(int $branchId, ?int $personId, ?string $locale = null, ?string $promoCode = null): array;

    /**
     * Le prix que ce client paie au comptoir pour cette durée dans la succursale, ou null si elle
     * ne lui est pas vendue (pas en vente ici, ou réservée à une convention dont il n'est pas membre).
     */
    public function quote(string $publicId, int $branchId, ?int $personId, ?string $locale = null, ?string $promoCode = null): ?PriceQuote;

    /**
     * Ce qu'un client connu (lien de sa carte) peut reprendre en ligne pour renouveler son abonnement :
     * les durées de la même offre que celle de ce code (figé sur son droit), en vente dans la
     * succursale, chacune à son prix en ligne (promotion du site ou tarif réservé auquel il a droit ;
     * jamais une promotion « nouveaux clients »). Vide si ce n'est pas un abonnement ou s'il n'est
     * plus vendu ici.
     *
     * @return list<PriceQuote>
     */
    public function renewals(string $durationCode, int $branchId, int $personId, ?string $locale = null): array;

    /**
     * Les durées en vente sur le site, au prix en ligne : prix public ou promotion en cours pour
     * tout le monde (un code promo donné en ouvre une de plus). Une promotion « nouveaux clients »
     * s'y affiche (vérifiée à la commande puis à l'accueil), sauf pour un contact déjà client
     * ($returning).
     *
     * @return list<PriceQuote>
     */
    public function publicQuotes(int $branchId, ?string $locale = null, ?string $promoCode = null, bool $returning = false): array;

    /** Le prix en ligne de cette durée, ou null si elle n'est pas en vente sur le site ici. */
    public function publicQuote(string $publicId, int $branchId, ?string $locale = null, ?string $promoCode = null, bool $returning = false): ?PriceQuote;

    /**
     * La promotion de ce code, si elle s'applique aujourd'hui dans la succursale (au comptoir ou
     * sur le site) : son nom et sa remise (« Promo de Noël −20 % »). Null si le code n'existe pas,
     * est fini, plein, ou ne vaut pas ici.
     */
    public function promoCode(string $code, int $branchId, bool $online, ?string $locale = null): ?string;

    /**
     * Une vente ou une commande prend une place sur la promotion appliquée. Refusé si la
     * promotion vient de finir ou d'être remplie, sauf commande déjà payée (force).
     *
     * @param  string  $source  « sale » (comptoir) ou « order » (site)
     *
     * @throws InvalidOffer
     */
    public function claimPromotion(string $promotionPublicId, int $branchId, ?int $personId, string $source, string $reference, bool $force = false): void;

    /** Une vente remboursée rend ses places de promotion. */
    public function releasePromotions(string $reference): void;

    /** La promotion est réservée aux nouveaux clients (vérifié à l'activation d'une commande en ligne). */
    public function isForNewClients(string $promotionPublicId): bool;

    /**
     * Les tarifs réservés d'une offre, par leur nom (« Ministère de la Justice », « Étudiants ») : le
     * site les annonce, ils s'appliquent à l'accueil sur justificatif.
     *
     * @return list<string>
     */
    public function reservedRates(string $offerPublicId, ?string $locale = null): array;

    /**
     * Les frais d'inscription qu'un nouveau client (jamais eu d'abonnement ni de carnet) paie avec
     * cette vente dans la succursale, sur une ligne à part : null si la succursale n'en demande pas,
     * ou si aucune ligne n'est un abonnement ou un carnet. Offerts quand une promotion retenue sur
     * une ligne les offre. Savoir si le client est nouveau revient à l'appelant.
     *
     * @param  list<PriceQuote>  $quotes  les lignes de la vente, à leur prix retenu
     */
    public function registrationFee(int $branchId, array $quotes, ?string $locale = null): ?RegistrationFee;

    /**
     * Ce que donnent à la porte les formules derrière ces codes de durée (ceux rangés sur les droits) :
     * heures d'accès et visites dans une autre salle, par code. Un code inconnu (reprise) n'a pas
     * d'entrée : accès à toute heure, aucune visite.
     *
     * @param  list<string>  $durationCodes
     * @return array<string, OfferAccess>
     */
    public function accessRules(array $durationCodes, ?string $locale = null): array;

    /**
     * Les abonnements et carnets en cours (ni archivés ni brouillons), pour Réglages › Accès.
     *
     * @return list<OfferAccess>
     */
    public function accessList(?string $locale = null): array;

    /**
     * Règle les heures d'accès, les visites dans une autre salle et les invités d'une formule.
     *
     * @param  list<array{days: list<int>, from: string, to: string}>  $slots
     *
     * @throws InvalidOffer
     */
    public function setAccess(string $offerPublicId, array $slots, int $visits, ?int $by = null, int $guests = 0): OfferAccess;
}
