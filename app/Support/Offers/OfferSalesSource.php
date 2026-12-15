<?php

declare(strict_types=1);

namespace App\Support\Offers;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Un module qui vend des offres (comptoir, site) et sait dire combien depuis une date.
 */
interface OfferSalesSource
{
    /**
     * Ventes non remboursées depuis $since, montant après remise, dans la devise de l'organisation.
     *
     * @param  array<string, list<string>>  $groups  clé (une offre) => codes de ses durées
     * @param  list<int>  $branchIds  vide = toutes
     * @return array<string, OfferSalesFigure>
     */
    public function sales(array $groups, CarbonImmutable $since, array $branchIds = []): array;

    /**
     * Ce que le client a payé pour ce droit d'accès, remise déduite, si ce module l'a vendu
     * (et pas remboursé) ; null sinon.
     */
    public function paidFor(int $entitlementId): ?Money;
}
