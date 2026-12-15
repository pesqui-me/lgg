<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Trace qu'une alerte de stock est partie aujourd'hui pour ce produit dans cette salle :
 * le gérant n'en reçoit qu'une par jour, même si le stock bouge encore.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property string $kind
 * @property CarbonImmutable $day
 * @property CarbonImmutable $created_at
 */
final class StockAlert extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'stock_alerts';

    protected $fillable = ['branch_id', 'product_id', 'kind', 'day'];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'product_id' => 'integer',
            'day' => 'immutable_date',
        ];
    }
}
