<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\CountReason;
use App\Modules\Inventory\Enums\MovementKind;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un mouvement de stock dans une salle (règle 5 : ajout seul, jamais modifié ni effacé).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property MovementKind $kind
 * @property int $quantity
 * @property int|null $unit_cost_minor
 * @property string|null $currency
 * @property int|null $counted
 * @property CountReason|null $reason
 * @property string|null $supplier
 * @property string|null $note
 * @property string|null $reference
 * @property string|null $source_id
 * @property int|null $stock_count_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Product $product
 */
final class StockMovement extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    protected $table = 'stock_movements';

    protected $fillable = ['branch_id', 'product_id', 'kind', 'quantity', 'unit_cost_minor', 'currency', 'counted', 'reason', 'supplier', 'note', 'reference', 'source_id', 'stock_count_id', 'created_by'];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'product_id' => 'integer',
            'kind' => MovementKind::class,
            'quantity' => 'integer',
            'unit_cost_minor' => 'integer',
            'counted' => 'integer',
            'reason' => CountReason::class,
            'stock_count_id' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
