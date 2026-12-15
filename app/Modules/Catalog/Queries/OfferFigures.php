<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Money\Money;
use App\Support\Offers\OfferHolders;
use App\Support\Offers\OfferSales;
use App\Support\Offers\OfferSalesFigure;
use App\Support\Offers\OfferUsage;
use Carbon\CarbonImmutable;

/**
 * Les chiffres d'une ou plusieurs offres : clients actifs, nouveaux du mois, renouvellement,
 * ventes et montant sur 30 jours. Une offre est reconnue par les codes de toutes ses durées,
 * archivées comprises, car ils restent dans les droits et les ventes passés.
 */
final readonly class OfferFigures
{
    public const int SALES_DAYS = 30;

    public function __construct(
        private OfferSales $sales,
        private Settings $settings,
    ) {}

    /**
     * @param  array<int, string>  $offers  id de l'offre => identifiant public
     * @param  list<int>  $branchIds  succursales regardées ; vide = toutes
     * @return array<string, array{usage: OfferUsage, sales: OfferSalesFigure, amount: Money}>
     */
    public function handle(array $offers, array $branchIds = []): array
    {
        if ($offers === []) {
            return [];
        }

        $groups = array_fill_keys(array_values($offers), []);
        foreach (OfferDuration::withTrashed()->whereIn('offer_id', array_keys($offers))->get(['offer_id', 'code']) as $duration) {
            $groups[$offers[$duration->offer_id]][] = $duration->code;
        }

        $usage = app()->bound(OfferHolders::class) ? app(OfferHolders::class)->usage($groups, $branchIds) : [];
        $sales = $this->sales->sales($groups, CarbonImmutable::now()->subDays(self::SALES_DAYS), $branchIds);
        $currency = (string) $this->settings->get('organization.currency');

        $figures = [];
        foreach ($groups as $key => $codes) {
            $sold = $sales[$key] ?? new OfferSalesFigure;
            $figures[$key] = [
                'usage' => $usage[$key] ?? new OfferUsage,
                'sales' => $sold,
                'amount' => Money::of($sold->amountMinor, $currency),
            ];
        }

        return $figures;
    }
}
