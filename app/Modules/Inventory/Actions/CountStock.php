<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Data\CountLine;
use App\Modules\Inventory\Enums\CountReason;
use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Queries\StockLevels;
use App\Modules\Organization\Contracts\Branches;
use Illuminate\Support\Facades\DB;

/**
 * Valide un inventaire (gérant) : pour chaque produit compté, l'écart avec ce que NOGYM attendait
 * devient un mouvement, avec son motif (casse, périmé, vol, erreur). Un produit compté juste est
 * noté aussi (écart 0) : on sait quand il a été vérifié. Les produits non comptés ne bougent pas.
 */
final readonly class CountStock
{
    public const int MAX_COUNTED = 100_000;

    public function __construct(
        private Branches $branches,
        private StockLevels $levels,
        private CheckStockAlerts $alerts,
    ) {}

    /**
     * @param  list<CountLine>  $lines
     */
    public function handle(int $branchId, array $lines, ?int $by = null): StockCount
    {
        if (! $this->branches->exists($branchId)) {
            throw StockRefused::because('branch', 'branch');
        }
        if ($lines === []) {
            throw StockRefused::because('count_empty');
        }
        $products = Product::query()->whereIn('public_id', array_map(fn (CountLine $l): string => $l->productId, $lines))->get()->keyBy('public_id');

        $count = DB::transaction(function () use ($branchId, $lines, $products, $by): StockCount {
            $expected = $this->levels->in($branchId, array_values(array_map(intval(...), $products->pluck('id')->all())));
            $planned = [];
            foreach ($lines as $line) {
                $product = $products->get($line->productId);
                if (! $product instanceof Product) {
                    throw StockRefused::because('product_missing', 'product');
                }
                if ($line->counted < 0 || $line->counted > self::MAX_COUNTED) {
                    throw StockRefused::because('counted', 'counted.'.$line->productId, ['name' => $product->name->in()]);
                }
                $gap = $line->counted - ($expected[$product->id] ?? 0);
                $reason = match (true) {
                    $gap === 0 => null,
                    // En trop : seule une erreur de comptage l'explique (une livraison oubliée se saisit en
                    // réception). Un motif de perte resté d'une saisie précédente est donc ignoré.
                    $gap > 0 => CountReason::Error,
                    $line->reason === null => throw StockRefused::because('reason_required', 'reasons.'.$line->productId, ['name' => $product->name->in()]),
                    default => $line->reason,
                };
                $planned[$product->id] = ['product' => $product, 'counted' => $line->counted, 'gap' => $gap, 'reason' => $reason];
            }

            $count = StockCount::query()->create([
                'branch_id' => $branchId,
                'counted_by' => $by,
                'products_counted' => count($planned),
                'gaps' => count(array_filter($planned, fn (array $p): bool => $p['gap'] !== 0)),
            ]);
            foreach ($planned as $productId => $p) {
                StockMovement::query()->create([
                    'branch_id' => $branchId,
                    'product_id' => $productId,
                    'kind' => MovementKind::Count,
                    'quantity' => $p['gap'],
                    'counted' => $p['counted'],
                    'reason' => $p['reason'],
                    'stock_count_id' => $count->id,
                    'created_by' => $by,
                ]);
            }

            return $count;
        });

        // Ce qui est passé sous le seuil prévient le gérant (une fois par jour au plus).
        $this->alerts->handle($branchId, array_values(array_map(intval(...), $products->pluck('id')->all())));

        return $count;
    }
}
