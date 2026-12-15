<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Une ligne rendue : combien, pour quelle valeur, et si le produit est revenu dans le stock.
 *
 * @property int $id
 * @property int $sale_refund_id
 * @property int $sale_line_id
 * @property int $quantity
 * @property int $value_minor
 * @property bool $restocked
 * @property-read SaleRefund $refund
 * @property-read SaleLine $line
 */
final class SaleRefundLine extends Model
{
    public $timestamps = false;

    protected $table = 'sale_refund_lines';

    protected $fillable = ['sale_refund_id', 'sale_line_id', 'quantity', 'value_minor', 'restocked'];

    /**
     * @return BelongsTo<SaleRefund, $this>
     */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(SaleRefund::class, 'sale_refund_id');
    }

    /**
     * @return BelongsTo<SaleLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(SaleLine::class, 'sale_line_id');
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Les retours sont en ajout seul.'));
        self::deleting(fn (): never => throw new LogicException('Les retours sont en ajout seul.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'value_minor' => 'integer', 'restocked' => 'boolean'];
    }
}
