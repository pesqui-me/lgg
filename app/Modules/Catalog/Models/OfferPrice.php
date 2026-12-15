<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prix d'une durée d'offre dans une succursale (offer_id est repris pour lister vite une offre).
 *
 * @property int $id
 * @property int $offer_id
 * @property int|null $offer_duration_id
 * @property int $branch_id
 * @property int $amount_minor
 * @property string $currency
 * @property Money $price
 * @property bool $is_available
 * @property-read Offer $offer
 * @property-read OfferDuration|null $duration
 */
final class OfferPrice extends Model
{
    use BelongsToBranch;

    protected $table = 'offer_prices';

    protected $fillable = ['offer_id', 'offer_duration_id', 'branch_id', 'price', 'is_available'];

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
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
            'offer_id' => 'integer',
            'offer_duration_id' => 'integer',
            'branch_id' => 'integer',
            'amount_minor' => 'integer',
            'price' => MoneyCast::class.':amount_minor,currency',
            'is_available' => 'boolean',
        ];
    }
}
