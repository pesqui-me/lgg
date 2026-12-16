<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Actions\ReturnStock;
use App\Modules\Inventory\Actions\WithdrawStock;
use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Inventory\Data\SellableProduct;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/** Le stock vu de la caisse : les produits en vente de la salle, et ce qu'une vente fait bouger. */
final readonly class InventoryStock implements Stock
{
    public const int RECENT_DAYS = 30;

    public function __construct(
        private StockLevels $levels,
        private WithdrawStock $withdraw,
        private ReturnStock $return,
    ) {}

    public function sellable(int $branchId, string $locale): array
    {
        $products = $this->describe(Product::query()->get(), $branchId, $locale);
        $order = array_flip(array_map(fn (ProductCategory $c): string => $c->value, ProductCategory::cases()));
        // Les plus vendus d'abord : ce qu'on touche le plus est sous le pouce.
        usort($products, fn (SellableProduct $a, SellableProduct $b): int => [-$a->soldRecently, $order[$a->category] ?? 9, mb_strtolower($a->name)]
            <=> [-$b->soldRecently, $order[$b->category] ?? 9, mb_strtolower($b->name)]);

        return $products;
    }

    public function find(string $code, int $branchId, string $locale): ?SellableProduct
    {
        $code = (string) preg_replace('/\s+/u', '', $code);
        if ($code === '') {
            return null;
        }
        $product = Product::query()->where('barcode', $code)->first()
            ?? Product::query()->whereRaw('UPPER(code) = ?', [mb_strtoupper($code)])->first();

        return $product !== null ? ($this->describe(new Collection([$product]), $branchId, $locale)[0] ?? null) : null;
    }

    public function priced(array $publicIds, int $branchId, string $locale): array
    {
        if ($publicIds === []) {
            return [];
        }
        $found = [];
        foreach ($this->describe(Product::query()->whereIn('public_id', $publicIds)->get(), $branchId, $locale) as $product) {
            $found[$product->publicId] = $product;
        }

        return $found;
    }

    public function withdraw(int $branchId, array $quantities, string $reference, string $sourceId, ?int $by = null): void
    {
        $this->withdraw->handle($branchId, $quantities, $reference, $sourceId, $by);
    }

    public function putBack(int $branchId, array $quantities, string $reference, string $sourceId, ?int $by = null): void
    {
        $this->return->handle($branchId, $quantities, $reference, $sourceId, $by);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return list<SellableProduct>
     */
    private function describe(Collection $products, int $branchId, string $locale): array
    {
        if ($products->isEmpty()) {
            return [];
        }
        $ids = array_values(array_map(intval(...), $products->pluck('id')->all()));
        $stock = $this->levels->in($branchId, $ids);
        $sold = $this->levels->soldSince($branchId, CarbonImmutable::now()->subDays(self::RECENT_DAYS), $ids);

        return array_values($products->map(fn (Product $p): SellableProduct => new SellableProduct(
            publicId: $p->public_id,
            code: $p->code,
            barcode: $p->barcode,
            name: $p->name->in($locale),
            category: $p->category->value,
            categoryLabel: $p->category->label($locale),
            icon: $p->category->icon(),
            photoUrl: $p->photoUrl(),
            price: $p->price,
            stock: $stock[$p->id] ?? 0,
            threshold: $p->low_stock_threshold,
            soldRecently: $sold[$p->id] ?? 0,
        ))->all());
    }
}
