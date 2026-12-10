<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prix d'une offre dans une succursale.
 *
 * @property int $id
 * @property int $offer_id
 * @property int $branch_id
 * @property int $amount_minor
 * @property string $currency
 * @property Money $price
 * @property bool $is_available
 * @property-read Offer $offer
 */
final class OfferPrice extends Model
{
    use BelongsToBranch;

    protected $table = 'offer_prices';

    protected $fillable = ['offer_id', 'branch_id', 'price', 'is_available'];

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offer_id' => 'integer',
            'branch_id' => 'integer',
            'amount_minor' => 'integer',
            'price' => MoneyCast::class.':amount_minor,currency',
            'is_available' => 'boolean',
        ];
    }
}
