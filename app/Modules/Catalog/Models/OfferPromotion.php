<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Enums\PromotionState;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Promotion datée : une remise en % ou en montant sur plusieurs durées, dans certaines
 * succursales, au comptoir et/ou sur le site. Elle ne se supprime jamais.
 *
 * @property int $id
 * @property string $public_id
 * @property TranslatableText $name
 * @property PromotionDiscount $discount_kind
 * @property int|null $percent
 * @property int|null $amount_minor
 * @property string|null $currency
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property PromotionAudience $audience
 * @property bool $at_desk
 * @property bool $on_site
 * @property string|null $code
 * @property int|null $max_uses
 * @property bool $waives_fee
 * @property CarbonImmutable|null $stopped_at
 * @property int|null $stopped_by
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, OfferDuration> $durations
 * @property-read Collection<int, OfferPromotionUse> $uses
 * @property-read Collection<int, OfferPromotionBranch> $branches
 * @property int|null $uses_count
 */
final class OfferPromotion extends Model
{
    use HasUlids;

    protected $table = 'offer_promotions';

    protected $fillable = [
        'name', 'discount_kind', 'percent', 'amount_minor', 'currency', 'starts_on', 'ends_on', 'audience',
        'at_desk', 'on_site', 'code', 'max_uses', 'waives_fee', 'stopped_at', 'stopped_by', 'created_by', 'updated_by',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * @return BelongsToMany<OfferDuration, $this>
     */
    public function durations(): BelongsToMany
    {
        return $this->belongsToMany(OfferDuration::class, 'offer_promotion_durations', 'offer_promotion_id', 'offer_duration_id')->withTrashed();
    }

    /**
     * @return HasMany<OfferPromotionUse, $this>
     */
    public function uses(): HasMany
    {
        return $this->hasMany(OfferPromotionUse::class)->whereNull('released_at');
    }

    /**
     * @return HasMany<OfferPromotionBranch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(OfferPromotionBranch::class);
    }

    /**
     * @return list<int>
     */
    public function branchIds(): array
    {
        return array_values(array_map(fn (OfferPromotionBranch $b): int => $b->branch_id, $this->branches->sortBy('branch_id')->all()));
    }

    public function amount(): ?Money
    {
        return $this->discount_kind === PromotionDiscount::Amount && $this->amount_minor !== null && $this->currency !== null
            ? Money::of($this->amount_minor, $this->currency)
            : null;
    }

    /**
     * Le prix promotionnel d'un prix public ; null si la remise n'a pas de sens ici (montant dans
     * une autre devise, ou qui rendrait l'offre gratuite).
     */
    public function apply(Money $price): ?Money
    {
        if ($this->discount_kind === PromotionDiscount::Percent) {
            $percent = (int) $this->percent;
            if ($percent < 1 || $percent > 99) {
                return null;
            }
            $new = $price->minus($price->percentage($percent * 100));
        } else {
            $amount = $this->amount();
            if ($amount === null || $amount->currency->code !== $price->currency->code) {
                return null;
            }
            $new = $price->minus($amount);
        }

        return $new->isPositive() ? $new : null;
    }

    /**
     * État vu un jour donné (AAAA-MM-JJ), avec le nombre de places prises.
     */
    public function stateOn(string $day, ?int $used = null): PromotionState
    {
        if ($this->stopped_at !== null) {
            return PromotionState::Stopped;
        }
        if ($day > $this->ends_on->toDateString()) {
            return PromotionState::Finished;
        }
        if ($day < $this->starts_on->toDateString()) {
            return PromotionState::Scheduled;
        }
        $used ??= $this->uses_count ?? $this->uses()->count();
        if ($this->max_uses !== null && $used >= $this->max_uses) {
            return PromotionState::Exhausted;
        }

        return PromotionState::Running;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => TranslatableCast::class,
            'discount_kind' => PromotionDiscount::class,
            'percent' => 'integer',
            'amount_minor' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'audience' => PromotionAudience::class,
            'at_desk' => 'boolean',
            'on_site' => 'boolean',
            'max_uses' => 'integer',
            'waives_fee' => 'boolean',
            'stopped_at' => 'immutable_datetime',
            'stopped_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
