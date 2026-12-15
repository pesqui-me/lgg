<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Site\Models\SiteOrder;
use App\Support\Money\Money;
use App\Support\Offers\OfferSalesFigure;
use App\Support\Offers\OfferSalesSource;
use Carbon\CarbonImmutable;

/**
 * Ce que le site a vendu de chaque offre : commandes payées en ligne.
 */
final readonly class SiteOfferSales implements OfferSalesSource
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

        $orders = SiteOrder::query()->withoutGlobalScope('branch')
            ->whereIn('offer_code', array_values(array_unique($codes)))
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $since)
            ->when($branchIds !== [], fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->get();

        foreach ($groups as $key => $groupCodes) {
            $figure = new OfferSalesFigure;
            foreach ($orders->whereIn('offer_code', $groupCodes) as $order) {
                $figure = $figure->plus(new OfferSalesFigure(1, $order->amount_minor, [$order->branch_id => $order->amount_minor]));
            }
            $result[$key] = $figure;
        }

        return $result;
    }

    public function paidFor(int $entitlementId): ?Money
    {
        $order = SiteOrder::query()->withoutGlobalScope('branch')
            ->where('entitlement_id', $entitlementId)
            ->whereNotNull('paid_at')
            ->first();

        return $order?->amount;
    }
}
