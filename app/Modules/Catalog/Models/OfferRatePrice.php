<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prix réservé d'une durée ; une durée sans ligne n'a pas de tarif réservé.
 *
 * @property int $id
 * @property int $offer_rate_id
 * @property int $offer_duration_id
 * @property int $amount_minor
 * @property string $currency
 * @property Money $price
 * @property-read OfferRate $rate
 * @property-read OfferDuration $duration
 */
final class OfferRatePrice extends Model
{
    protected $table = 'offer_rate_prices';

    protected $fillable = ['offer_rate_id', 'offer_duration_id', 'price'];

    /**
     * @return BelongsTo<OfferRate, $this>
     */
    public function rate(): BelongsTo
    {
        return $this->belongsTo(OfferRate::class, 'offer_rate_id');
    }

    /**
     * @return BelongsTo<OfferDuration, $this>
     */
    public function duration(): BelongsTo
    {
        return $this->belongsTo(OfferDuration::class, 'offer_duration_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offer_rate_id' => 'integer',
            'offer_duration_id' => 'integer',
            'amount_minor' => 'integer',
            'price' => MoneyCast::class.':amount_minor,currency',
        ];
    }
}
