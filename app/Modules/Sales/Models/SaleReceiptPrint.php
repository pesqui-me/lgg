<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une impression du reçu d'une vente (ajout seul). La succursale est celle de la vente.
 *
 * @property int $id
 * @property int $sale_id
 * @property bool $duplicate
 * @property int|null $printed_by
 * @property CarbonImmutable $created_at
 * @property-read Sale $sale
 */
final class SaleReceiptPrint extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'sale_receipt_prints';

    protected $fillable = ['sale_id', 'duplicate', 'printed_by'];

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duplicate' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
