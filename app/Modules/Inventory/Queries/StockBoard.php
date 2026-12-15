<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Models\Product;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * L'écran « Produits et stock » d'une salle : chaque produit avec son prix, son coût moyen, son
 * stock et son seuil ; en tête, ce qui demande d'agir (stock négatif d'abord, puis bas).
 */
final readonly class StockBoard
{
    public const array FILTERS = ['all', 'reorder', 'drink', 'supplement', 'accessory', 'other', 'archived'];

    public function __construct(private StockLevels $levels) {}

    /**
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     alerts: list<array{publicId: string, name: string, stock: int, threshold: int, kind: string}>,
     *     chips: list<array{key: string, label: string, count: int}>,
     *     products: int,
     *     value: string,
     *     currency: string|null,
     * }
     */
    public function handle(int $branchId, string $filter, string $locale, bool $withArchived = false): array
    {
        $products = Product::withTrashed()->get();
        $ids = array_values(array_map(intval(...), $products->pluck('id')->all()));
        $levels = $this->levels->in($branchId, $ids);
        $costs = $this->levels->averageCosts($branchId, $ids);
        $sold = $this->levels->soldSince($branchId, CarbonImmutable::now()->subDays(InventoryStock::RECENT_DAYS), $ids);

        $all = [];
        $value = null;
        foreach ($products as $product) {
            $stock = $levels[$product->id] ?? 0;
            $cost = $costs[$product->id] ?? null;
            $archived = $product->deleted_at !== null;
            $state = match (true) {
                $stock < 0 => 'negative',
                $product->low_stock_threshold > 0 && $stock <= $product->low_stock_threshold => 'low',
                default => 'ok',
            };
            if (! $archived && $cost !== null && $stock > 0) {
                $worth = Money::of($cost * $stock, $product->currency);
                $value = $value === null ? $worth : $value->plus($worth);
            }
            $all[] = [
                'publicId' => $product->public_id,
                'code' => $product->code,
                'name' => $product->name->in($locale),
                'category' => $product->category->value,
                'categoryLabel' => $product->category->label($locale),
                'icon' => $product->category->icon(),
                'photo' => $product->photoUrl(),
                'barcode' => $product->barcode,
                'price' => $product->price->format($locale),
                'priceMinor' => $product->price_minor,
                'cost' => $cost !== null ? Money::of($cost, $product->currency)->format($locale) : null,
                'costMinor' => $cost,
                'margin' => $cost !== null && $product->price_minor > 0 ? (int) round(($product->price_minor - $cost) * 100 / $product->price_minor) : null,
                'stock' => $stock,
                'threshold' => $product->low_stock_threshold,
                'sold' => $sold[$product->id] ?? 0,
                'state' => $state,
                'archived' => $archived,
            ];
        }
        usort($all, fn (array $a, array $b): int => [$this->categoryRank($a['category']), mb_strtolower($a['name'])] <=> [$this->categoryRank($b['category']), mb_strtolower($b['name'])]);

        $active = array_values(array_filter($all, fn (array $r): bool => ! $r['archived']));
        $alerts = [];
        foreach ($active as $row) {
            if ($row['state'] !== 'ok') {
                $alerts[] = ['publicId' => $row['publicId'], 'name' => $row['name'], 'stock' => $row['stock'], 'threshold' => $row['threshold'], 'kind' => $row['state']];
            }
        }
        // Le stock négatif d'abord : c'est une anomalie, le stock bas une simple commande à passer.
        usort($alerts, fn (array $a, array $b): int => [$a['kind'] === 'negative' ? 0 : 1, $a['stock'] - $a['threshold']] <=> [$b['kind'] === 'negative' ? 0 : 1, $b['stock'] - $b['threshold']]);

        $chips = [['key' => 'all', 'label' => Translate::text('inventory::inventory.filters.all', locale: $locale), 'count' => count($active)]];
        if ($alerts !== []) {
            $chips[] = ['key' => 'reorder', 'label' => Translate::text('inventory::inventory.filters.reorder', locale: $locale), 'count' => count($alerts)];
        }
        foreach (ProductCategory::cases() as $category) {
            $n = count(array_filter($active, fn (array $r): bool => $r['category'] === $category->value));
            if ($n > 0) {
                $chips[] = ['key' => $category->value, 'label' => $category->label($locale), 'count' => $n];
            }
        }
        $archivedCount = count($all) - count($active);
        if ($withArchived && $archivedCount > 0) {
            $chips[] = ['key' => 'archived', 'label' => Translate::text('inventory::inventory.filters.archived', locale: $locale), 'count' => $archivedCount];
        }

        $rows = match ($filter) {
            'archived' => $withArchived ? array_values(array_filter($all, fn (array $r): bool => $r['archived'])) : [],
            'reorder' => array_values(array_filter($active, fn (array $r): bool => $r['state'] !== 'ok')),
            'all' => $active,
            default => array_values(array_filter($active, fn (array $r): bool => $r['category'] === $filter)),
        };

        return [
            'rows' => $rows,
            'alerts' => $alerts,
            'chips' => $chips,
            'products' => count($active),
            'value' => $value?->format($locale) ?? '',
            'currency' => $products->first()?->currency,
        ];
    }

    private function categoryRank(string $category): int
    {
        $order = array_map(fn (ProductCategory $c): string => $c->value, ProductCategory::cases());

        return (int) array_search($category, $order, true);
    }
}
