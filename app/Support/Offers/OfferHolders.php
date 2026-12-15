<?php

declare(strict_types=1);

namespace App\Support\Offers;

/**
 * Les clients qui tiennent une offre, fournis par le module des droits d'accès et lus par le
 * catalogue sans connaître ses tables. Une offre est reconnue par les codes de ses durées, figés à
 * la vente.
 */
interface OfferHolders
{
    /** Période regardée pour la part de renouvellement. */
    public const int RENEW_WINDOW_DAYS = 90;

    /**
     * @param  array<string, list<string>>  $groups  clé (une offre) => codes de ses durées
     * @param  list<int>  $branchIds  succursales où le droit a été vendu ; vide = toutes
     * @return array<string, OfferUsage>
     */
    public function usage(array $groups, array $branchIds = []): array;

    /**
     * Clients dont un droit de ces codes finit entre deux jours (AAAA-MM-JJ, inclus).
     *
     * @param  list<string>  $codes
     * @param  list<int>  $branchIds
     */
    public function endingBetween(array $codes, string $from, string $to, array $branchIds = []): int;

    /**
     * Une personne qui n'a jamais eu d'abonnement ni de carnet : une découverte ou une séance ne
     * compte pas, un droit annulé (vente remboursée) non plus.
     */
    public function isNewClient(int $personId): bool;

    /**
     * Où en est cette personne, vue de la caisse le jour donné (AAAA-MM-JJ) : un droit annulé
     * (vente remboursée) ne compte pas.
     */
    public function standing(int $personId, string $today): HolderStanding;
}
