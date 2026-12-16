<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Events\StockRanLow;
use App\Modules\Inventory\Events\StockWentNegative;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockAlert;
use App\Modules\Inventory\Queries\StockLevels;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;

/**
 * Après un mouvement : un stock négatif (vendu alors qu'il n'y avait plus rien, une réception
 * oubliée) ou passé sous le seuil prévient le gérant de la salle. Une alerte par produit et par
 * jour au plus, même si le stock continue de bouger.
 */
final readonly class CheckStockAlerts
{
    public const string LOW = 'low';

    public const string NEGATIVE = 'negative';

    public function __construct(
        private StockLevels $levels,
        private Branches $branches,
        private Settings $settings,
    ) {}

    /**
     * @param  list<int>  $productIds
     * @return list<string> les alertes parties, « negative:12 » ou « low:12 »
     */
    public function handle(int $branchId, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $levels = $this->levels->in($branchId, $productIds);
        $today = CarbonImmutable::now($this->branches->timezone($branchId) ?? 'UTC')->startOfDay();
        $locale = (string) $this->settings->get('organization.locale');
        $branch = $this->branches->names([$branchId])[$branchId] ?? '';
        $sent = [];

        foreach (Product::query()->whereIn('id', $productIds)->get() as $product) {
            $stock = $levels[$product->id] ?? 0;
            $kind = match (true) {
                $stock < 0 => self::NEGATIVE,
                $product->low_stock_threshold > 0 && $stock <= $product->low_stock_threshold => self::LOW,
                default => null,
            };
            if ($kind === null) {
                continue;
            }
            $inserted = StockAlert::query()->insertOrIgnore([
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'kind' => $kind,
                'day' => $today->toDateString(),
                'created_at' => CarbonImmutable::now(),
            ]);
            if ($inserted === 0) {
                continue;
            }
            $name = $product->name->in($locale);
            $link = route('inventory.index', ['salle' => $branchId, 'filtre' => 'reorder'], false);
            if ($kind === self::NEGATIVE) {
                StockWentNegative::dispatch($branchId, $branch, $name, $stock, $link);
            } else {
                StockRanLow::dispatch($branchId, $branch, $name, $stock, $product->low_stock_threshold, $link);
            }
            $sent[] = $kind.':'.$product->id;
        }

        return $sent;
    }
}
