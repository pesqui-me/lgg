<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Sales\Models\SaleLine;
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
}
