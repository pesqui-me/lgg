<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Un inventaire validé par le gérant : combien de produits comptés, combien d'écarts.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int|null $counted_by
 * @property int $products_counted
 * @property int $gaps
 * @property CarbonImmutable $created_at
 */
final class StockCount extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'stock_counts';

    protected $fillable = ['branch_id', 'counted_by', 'products_counted', 'gaps'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'counted_by' => 'integer',
            'products_counted' => 'integer',
            'gaps' => 'integer',
        ];
    }
}
