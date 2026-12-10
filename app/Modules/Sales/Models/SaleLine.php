<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne de vente : une offre, figée au moment de la vente, et le droit d'accès créé.
 *
 * @property int $id
 * @property int $sale_id
 * @property int|null $offer_id
 * @property string $offer_code
 * @property string $label
 * @property int $quantity
 * @property int $unit_price_minor
 * @property int $total_minor
 * @property CarbonImmutable|null $starts_on
 * @property int|null $entitlement_id
 * @property-read Sale $sale
 */
final class SaleLine extends Model
{
    protected $table = 'sale_lines';

    protected $fillable = [
        'sale_id', 'offer_id', 'offer_code', 'label', 'quantity', 'unit_price_minor', 'total_minor', 'starts_on', 'entitlement_id',
    ];

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function total(string $currency): Money
    {
        return Money::of($this->total_minor, $currency);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_minor' => 'integer',
            'total_minor' => 'integer',
            'starts_on' => 'immutable_date',
        ];
    }
}
