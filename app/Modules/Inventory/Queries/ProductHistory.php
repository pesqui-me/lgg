<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

/**
 * L'histoire du stock d'un produit dans une salle, du plus récent au plus ancien : chaque
 * mouvement, qui l'a fait, et le stock juste après.
 */
final readonly class ProductHistory
{
    public const int LIMIT = 60;

    public function __construct(
        private StockLevels $levels,
        private StaffDirectory $staff,
        private Branches $branches,
    ) {}

    /**
     * @return array{stock: int, rows: list<array{when: string, kind: string, label: string, quantity: int, after: int, detail: string, link: string|null, by: string}>, more: bool}
     */
    public function handle(Product $product, int $branchId, string $locale): array
    {
        $stock = $this->levels->of($branchId, $product->id);
        $movements = StockMovement::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->orderByDesc('id')
            ->limit(self::LIMIT + 1)
            ->get();
        $more = $movements->count() > self::LIMIT;
        $names = $this->staff->names(array_values(array_unique(array_map(intval(...), $movements->pluck('created_by')->filter()->all()))));
        $tz = $this->branches->timezone($branchId) ?? 'UTC';

        $rows = [];
        $after = $stock;
        foreach ($movements->take(self::LIMIT) as $m) {
            $rows[] = [
                'when' => CarbonImmutable::parse($m->created_at)->setTimezone($tz)->settings(['locale' => $locale])->isoFormat('D MMM, HH:mm'),
                'kind' => $m->kind->value,
                'label' => $this->label($m),
                'quantity' => $m->quantity,
                'after' => $after,
                'detail' => $this->detail($m, $locale),
                'link' => $m->source_id !== null && Route::has('sales.show') ? route('sales.show', $m->source_id) : null,
                'by' => $m->created_by !== null ? ($names[$m->created_by] ?? '') : '',
            ];
            $after -= $m->quantity;
        }

        return ['stock' => $stock, 'rows' => $rows, 'more' => $more];
    }

    private function label(StockMovement $m): string
    {
        if ($m->kind === MovementKind::Count) {
            return Translate::text($m->quantity === 0 ? 'inventory::inventory.history.count_ok' : 'inventory::inventory.history.count_gap');
        }

        return $m->kind->label();
    }

    private function detail(StockMovement $m, string $locale): string
    {
        if ($m->kind === MovementKind::Sale || $m->kind === MovementKind::Return) {
            return (string) $m->reference;
        }
        if ($m->kind === MovementKind::Receipt) {
            $parts = [];
            if ($m->unit_cost_minor !== null && $m->currency !== null) {
                $parts[] = Translate::text('inventory::inventory.history.unit_cost', ['cost' => Money::of($m->unit_cost_minor, $m->currency)->format($locale)]);
            }
            if ($m->supplier !== null) {
                $parts[] = $m->supplier;
            }

            return implode(' · ', $parts);
        }
        $parts = [Translate::text('inventory::inventory.history.counted', ['count' => (string) $m->counted])];
        if ($m->reason !== null) {
            $parts[] = $m->reason->label();
        }

        return implode(' · ', $parts);
    }
}
