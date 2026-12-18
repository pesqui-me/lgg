<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableList;
use App\Support\I18n\TranslatableListCast;
use App\Support\I18n\TranslatableText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une offre du catalogue de l'organisation (« Illimité », « Carnet ») ; elle se vend en une ou
 * plusieurs durées, chacune avec son code et son prix dans chaque succursale.
 *
 * @property int $id
 * @property string $public_id
 * @property string $code
 * @property CarbonImmutable|null $code_locked_at
 * @property TranslatableText $name
 * @property TranslatableText $description
 * @property TranslatableList $highlights
 * @property OfferKind $kind
 * @property OfferStatus $status
 * @property bool $all_branches_access
 * @property list<array{days: list<int>, from: string, to: string}>|null $access_slots heures d'accès (vide = toute heure)
 * @property int $visits_elsewhere visites par mois dans une autre salle
 * @property int $guests_per_month invités inclus par mois
 * @property bool $allow_pause
 * @property bool $is_public
 * @property int|null $convention_id
 * @property int $sort_order
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Collection<int, OfferDuration> $durations
 * @property-read Collection<int, OfferPrice> $prices
 * @property-read Collection<int, OfferRate> $rates
 */
final class Offer extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $table = 'offers';

    protected $fillable = [
        'code', 'code_locked_at', 'name', 'description', 'highlights', 'kind', 'status',
        'all_branches_access', 'allow_pause', 'access_slots', 'visits_elsewhere', 'guests_per_month', 'is_public', 'convention_id', 'sort_order',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * Durées en vente, de la plus courte à la plus longue.
     *
     * @return HasMany<OfferDuration, $this>
     */
    public function durations(): HasMany
    {
        return $this->hasMany(OfferDuration::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<OfferPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(OfferPrice::class);
    }

    /**
     * Tarifs réservés en cours, dans l'ordre choisi.
     *
     * @return HasMany<OfferRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(OfferRate::class)->orderBy('sort_order')->orderBy('id');
    }

    public function isLocked(): bool
    {
        return $this->code_locked_at !== null;
    }

    public function isDraft(): bool
    {
        return $this->status === OfferStatus::Draft;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'code_locked_at' => 'immutable_datetime',
            'name' => TranslatableCast::class,
            'description' => TranslatableCast::class,
            'highlights' => TranslatableListCast::class,
            'kind' => OfferKind::class,
            'status' => OfferStatus::class,
            'all_branches_access' => 'boolean',
            'allow_pause' => 'boolean',
            'access_slots' => 'array',
            'visits_elsewhere' => 'integer',
            'guests_per_month' => 'integer',
            'is_public' => 'boolean',
            'convention_id' => 'integer',
            'sort_order' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
