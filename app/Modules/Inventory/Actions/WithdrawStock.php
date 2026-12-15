<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;

/**
 * Sort du stock d'une salle ce qu'une vente emporte. La vente n'est jamais bloquée (décision 3) :
 * le stock peut passer sous zéro, et le gérant en est prévenu, comme d'un passage sous le seuil.
 */
final readonly class WithdrawStock
{
    public const int MAX_QUANTITY = 9_999;

    public function __construct(private CheckStockAlerts $alerts) {}

    /**
     * @param  array<string, int>  $quantities  produit (identifiant public) → quantité vendue
     */
    public function handle(int $branchId, array $quantities, string $reference, string $sourceId, ?int $by = null): void
    {
        $products = self::products($quantities);
        foreach ($quantities as $publicId => $quantity) {
            StockMovement::query()->create([
                'branch_id' => $branchId,
                'product_id' => $products[$publicId]->id,
                'kind' => MovementKind::Sale,
                'quantity' => -$quantity,
                'reference' => mb_substr($reference, 0, 40),
                'source_id' => mb_substr($sourceId, 0, 26),
                'created_by' => $by,
            ]);
        }
        $this->alerts->handle($branchId, array_values(array_map(fn (Product $p): int => $p->id, $products)));
    }

    /**
     * Les produits d'une vente ou d'un remboursement, même retirés de la vente depuis.
     *
     * @param  array<string, int>  $quantities
     * @return array<string, Product>
     */
    public static function products(array $quantities): array
    {
        if ($quantities === []) {
            throw StockRefused::because('product_missing', 'product');
        }
        foreach ($quantities as $quantity) {
            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw StockRefused::because('sold_quantity', 'quantity');
            }
        }
        $products = Product::withTrashed()->whereIn('public_id', array_keys($quantities))->get()->keyBy('public_id')->all();
        if (count($products) !== count($quantities)) {
            throw StockRefused::because('product_missing', 'product');
        }

        return $products;
    }
}
