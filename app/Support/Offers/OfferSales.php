<?php

declare(strict_types=1);

namespace App\Support\Offers;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Le registre des sources de ventes : le catalogue additionne le comptoir et le site sans
 * connaître leurs tables ; la caisse y lit le prix payé d'un droit (avoir d'un changement de
 * formule), qu'il ait été vendu au comptoir ou en ligne.
 */
final class OfferSales
{
    /** @var list<class-string<OfferSalesSource>> */
    private array $sources = [];

    /**
     * @param  class-string<OfferSalesSource>  $source
     */
    public function add(string $source): void
    {
        $this->sources[] = $source;
    }

    /**
     * @param  array<string, list<string>>  $groups
     * @param  list<int>  $branchIds
     * @return array<string, OfferSalesFigure>
     */
    public function sales(array $groups, CarbonImmutable $since, array $branchIds = []): array
    {
        $figures = array_map(fn (): OfferSalesFigure => new OfferSalesFigure, $groups);
        foreach ($this->sources as $class) {
            /** @var OfferSalesSource $source */
            $source = app($class);
            foreach ($source->sales($groups, $since, $branchIds) as $key => $figure) {
                if (isset($figures[$key])) {
                    $figures[$key] = $figures[$key]->plus($figure);
                }
            }
        }

        return $figures;
    }

    /** Le prix payé pour ce droit, là où il a été vendu ; null si aucune source ne le connaît. */
    public function paidFor(int $entitlementId): ?Money
    {
        foreach ($this->sources as $class) {
            /** @var OfferSalesSource $source */
            $source = app($class);
            $paid = $source->paidFor($entitlementId);
            if ($paid !== null) {
                return $paid;
            }
        }

        return null;
    }
}
