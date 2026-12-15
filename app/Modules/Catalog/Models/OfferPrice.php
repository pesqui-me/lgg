<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prix d'une durée d'offre dans une succursale (offer_id est repris pour lister vite une offre).
 * Un nouveau prix peut être programmé : à partir de next_from (jour de la succursale), il s'applique.
 *
 * @property int $id
 * @property int $offer_id
 * @property int|null $offer_duration_id
 * @property int $branch_id
 * @property int $amount_minor
 * @property string $currency
 * @property Money $price
 * @property bool $is_available
 * @property int|null $next_amount_minor
 * @property CarbonImmutable|null $next_from
 * @property-read Offer $offer
 * @property-read OfferDuration|null $duration
 */
final class OfferPrice extends Model
{
    use BelongsToBranch;

    protected $table = 'offer_prices';

    protected $fillable = ['offer_id', 'offer_duration_id', 'branch_id', 'price', 'is_available', 'next_amount_minor', 'next_from'];

    /** Le prix programmé, s'il y en a un. */
    public function nextPrice(): ?Money
    {
        return $this->next_amount_minor !== null && $this->next_from !== null
            ? Money::of($this->next_amount_minor, $this->currency)
            : null;
    }

    /** Le prix programmé est en vigueur ce jour-là (AAAA-MM-JJ, jour de la succursale). */
    public function nextAppliesOn(string $day): bool
    {
        return $this->nextPrice() !== null && $this->next_from?->toDateString() <= $day;
    }

    /** Le prix payé ce jour-là. */
    public function priceOn(string $day): Money
    {
        $next = $this->nextPrice();

        return $next !== null && $this->nextAppliesOn($day) ? $next : $this->price;
    }

    /** Un prix programmé reste à venir après ce jour-là. */
    public function hasPendingAfter(string $day): bool
    {
        return $this->nextPrice() !== null && ! $this->nextAppliesOn($day);
    }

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
            'next_amount_minor' => 'integer',
            'next_from' => 'immutable_date',
        ];
    }
}
