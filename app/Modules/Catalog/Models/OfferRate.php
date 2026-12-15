<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\RateAudience;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tarif réservé d'une offre : des prix plus bas pour les membres d'une convention ou sur pièce
 * justificative. Le même prix vaut dans toutes les succursales ; le prix public reste s'il est
 * plus bas.
 *
 * @property int $id
 * @property string $public_id
 * @property int $offer_id
 * @property RateAudience $audience
 * @property int|null $convention_id
 * @property string|null $proof_kind
 * @property TranslatableText $name
 * @property int $sort_order
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Offer $offer
 * @property-read Collection<int, OfferRatePrice> $prices
 */
final class OfferRate extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $table = 'offer_rates';

    protected $fillable = ['offer_id', 'audience', 'convention_id', 'proof_kind', 'name', 'sort_order'];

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
        return $this->belongsTo(Offer::class);
    }

    /**
     * @return HasMany<OfferRatePrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(OfferRatePrice::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offer_id' => 'integer',
            'audience' => RateAudience::class,
            'convention_id' => 'integer',
            'name' => TranslatableCast::class,
            'sort_order' => 'integer',
        ];
    }
}
