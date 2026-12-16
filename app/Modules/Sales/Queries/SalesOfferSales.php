<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Sales\Models\SaleLine;
use App\Support\Money\Money;
use App\Support\Offers\OfferSalesFigure;
use App\Support\Offers\OfferSalesSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ce que le comptoir a vendu de chaque offre : ventes non remboursées, remise de la vente
 * répartie sur ses lignes.
 */
final readonly class SalesOfferSales implements OfferSalesSource
{
    public function sales(array $groups, CarbonImmutable $since, array $branchIds = []): array
    {
        $codes = [];
        foreach ($groups as $group) {
            array_push($codes, ...$group);
        }
        $result = array_map(fn (): OfferSalesFigure => new OfferSalesFigure, $groups);
        if ($codes === []) {
            return $result;
        }

        $lines = SaleLine::query()
            ->with(['sale' => fn ($q) => $q->withoutGlobalScope('branch')])
            ->whereIn('offer_code', array_values(array_unique($codes)))
            // Une formule rendue (remboursement partiel) ne compte plus.
            ->whereDoesntHave('refundLines')
            ->whereHas('sale', fn (Builder $q) => $q->withoutGlobalScope('branch')
                ->whereNull('refunded_at')
                ->where('created_at', '>=', $since)
                ->when($branchIds !== [], fn (Builder $q) => $q->whereIn('branch_id', $branchIds)))
            ->get();

        foreach ($groups as $key => $groupCodes) {
            $figure = new OfferSalesFigure;
            foreach ($lines->whereIn('offer_code', $groupCodes) as $line) {
                $sale = $line->sale;
                $amount = $sale->subtotal_minor > 0
                    ? intdiv($line->total_minor * $sale->total_minor, $sale->subtotal_minor)
                    : 0;
                $figure = $figure->plus(new OfferSalesFigure($line->quantity, $amount, [$sale->branch_id => $amount]));
            }
            $result[$key] = $figure;
        }

        return $result;
    }

    /**
     * Le prix de la ligne, moins sa part de la remise de la vente (répartie sur les offres, pas
     * sur les frais d'inscription). L'avoir d'un changement de formule n'est pas une remise : la
     * formule vaut son prix entier.
     */
    public function paidFor(int $entitlementId): ?Money
    {
        $line = SaleLine::query()
            ->with(['sale' => fn ($q) => $q->withoutGlobalScope('branch')->with('lines')])
            ->where('entitlement_id', $entitlementId)
            ->first();
        if ($line === null || $line->sale->refunded_at !== null || $line->refundLines()->exists()) {
            return null;
        }
        $sale = $line->sale;
        $offers = (int) $sale->lines->filter(fn (SaleLine $l): bool => ! $l->isRegistrationFee())->sum('total_minor');
        $share = $offers > 0 ? intdiv($sale->discount_minor * $line->total_minor, $offers) : 0;

        return Money::of(max(0, $line->total_minor - $share), $sale->currency);
    }
}
