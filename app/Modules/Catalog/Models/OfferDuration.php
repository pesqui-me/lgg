<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\DurationUnit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ce qui se vend vraiment : « Illimité 3 mois » (ILLIMITE-3M), « Carnet 10 séances » (CARNET-10).
 * Son identifiant public est celui que la caisse, le site et les droits d'accès retiennent.
 *
 * @property int $id
 * @property string $public_id
 * @property int $offer_id
 * @property string $code
 * @property int|null $duration_value
 * @property DurationUnit|null $duration_unit
 * @property int|null $sessions
 * @property int $sort_order
 * @property CarbonImmutable|null $deleted_at
 * @property-read Offer $offer
 * @property-read Collection<int, OfferPrice> $prices
 */
final class OfferDuration extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $table = 'offer_durations';

    protected $fillable = ['offer_id', 'code', 'duration_value', 'duration_unit', 'sessions', 'sort_order'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class)->withTrashed();
    }

    /**
     * @return HasMany<OfferPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(OfferPrice::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offer_id' => 'integer',
            'duration_value' => 'integer',
            'duration_unit' => DurationUnit::class,
            'sessions' => 'integer',
            'sort_order' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
