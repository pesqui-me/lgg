<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une offre du catalogue de l'organisation ; ses prix sont propres à chaque succursale.
 *
 * @property int $id
 * @property string $public_id
 * @property string $code
 * @property TranslatableText $name
 * @property TranslatableText $description
 * @property OfferKind $kind
 * @property int|null $duration_value
 * @property DurationUnit|null $duration_unit
 * @property int|null $sessions
 * @property bool $all_branches_access
 * @property bool $is_public
 * @property int $sort_order
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Offer extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $table = 'offers';

    protected $fillable = [
        'code', 'name', 'description', 'kind', 'duration_value', 'duration_unit', 'sessions',
        'all_branches_access', 'is_public', 'sort_order',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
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
            'name' => TranslatableCast::class,
            'description' => TranslatableCast::class,
            'kind' => OfferKind::class,
            'duration_value' => 'integer',
            'duration_unit' => DurationUnit::class,
            'sessions' => 'integer',
            'all_branches_access' => 'boolean',
            'is_public' => 'boolean',
            'sort_order' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
