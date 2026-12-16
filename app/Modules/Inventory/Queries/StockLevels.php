<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use Carbon\CarbonImmutable;

/**
 * Le stock d'une salle n'est jamais stocké : c'est la somme des mouvements (décision 3).
 * Le coût moyen est la moyenne des réceptions, pondérée par les quantités reçues.
 */
final readonly class StockLevels
{
    /**
     * @param  list<int>|null  $productIds  null = tous
     * @return array<int, int> produit → quantité en stock (peut être négative)
     */
    public function in(int $branchId, ?array $productIds = null): array
    {
        $query = StockMovement::query()->where('branch_id', $branchId);
        if ($productIds !== null) {
            $query->whereIn('product_id', $productIds);
        }
        $levels = [];
        foreach ($query->groupBy('product_id')->selectRaw('product_id, SUM(quantity) AS total')->get() as $row) {
            $levels[(int) $row->getAttribute('product_id')] = (int) $row->getAttribute('total');
        }

        return $levels;
    }

    public function of(int $branchId, int $productId): int
    {
        return $this->in($branchId, [$productId])[$productId] ?? 0;
    }

    /**
     * @param  list<int>|null  $productIds
     * @return array<int, int> produit → coût moyen d'achat à l'unité, en unités mineures
     */
    public function averageCosts(int $branchId, ?array $productIds = null): array
    {
        $query = StockMovement::query()
            ->where('branch_id', $branchId)
            ->where('kind', MovementKind::Receipt->value)
            ->where('quantity', '>', 0)
            ->whereNotNull('unit_cost_minor');
        if ($productIds !== null) {
            $query->whereIn('product_id', $productIds);
        }
        $costs = [];
        foreach ($query->groupBy('product_id')->selectRaw('product_id, SUM(quantity * unit_cost_minor) AS spent, SUM(quantity) AS units')->get() as $row) {
            $units = (int) $row->getAttribute('units');
            if ($units > 0) {
                $costs[(int) $row->getAttribute('product_id')] = (int) round((int) $row->getAttribute('spent') / $units);
            }
        }

        return $costs;
    }

    /**
     * Le coût et le fournisseur de la dernière réception : ce que la réception suivante propose.
     *
     * @return array{cost: int, supplier: string|null}|null
     */
    public function lastReceipt(int $branchId, int $productId): ?array
    {
        $last = StockMovement::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->where('kind', MovementKind::Receipt->value)
            ->latest('id')
            ->first();

        return $last === null || $last->unit_cost_minor === null ? null : ['cost' => $last->unit_cost_minor, 'supplier' => $last->supplier];
    }

    /**
     * Tout ce qui a été reçu d'un produit dans la salle : unités et montant payé (coût moyen).
     *
     * @return array{units: int, spent: int}
     */
    public function receiptTotals(int $branchId, int $productId): array
    {
        $row = StockMovement::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->where('kind', MovementKind::Receipt->value)
            ->where('quantity', '>', 0)
            ->whereNotNull('unit_cost_minor')
            ->selectRaw('SUM(quantity * unit_cost_minor) AS spent, SUM(quantity) AS units')
            ->first();

        return ['units' => (int) $row?->getAttribute('units'), 'spent' => (int) $row?->getAttribute('spent')];
    }

    /**
     * Ce qui s'est vendu depuis une date, remboursements déduits.
     *
     * @param  list<int>|null  $productIds
     * @return array<int, int> produit → quantité vendue
     */
    public function soldSince(int $branchId, CarbonImmutable $since, ?array $productIds = null): array
    {
        $query = StockMovement::query()
            ->where('branch_id', $branchId)
            ->whereIn('kind', [MovementKind::Sale->value, MovementKind::Return->value])
            ->where('created_at', '>=', $since);
        if ($productIds !== null) {
            $query->whereIn('product_id', $productIds);
        }
        $sold = [];
        foreach ($query->groupBy('product_id')->selectRaw('product_id, SUM(quantity) AS total')->get() as $row) {
            $sold[(int) $row->getAttribute('product_id')] = max(0, -(int) $row->getAttribute('total'));
        }

        return $sold;
    }

    /** Combien de produits en vente demandent d'agir dans la salle : stock négatif ou sous le seuil. */
    public function alertCount(int $branchId): int
    {
        $levels = $this->in($branchId);
        $count = 0;
        foreach (Product::query()->get(['id', 'low_stock_threshold']) as $product) {
            $stock = $levels[$product->id] ?? 0;
            if ($stock < 0 || ($product->low_stock_threshold > 0 && $stock <= $product->low_stock_threshold)) {
                $count++;
            }
        }

        return $count;
    }
}
