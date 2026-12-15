<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferHistoryData;
use App\Modules\Catalog\Data\PromotionInput;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Enums\PromotionState;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Models\OfferPromotionBranch;
use App\Modules\Catalog\Queries\BranchToday;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\I18n\TranslatableText;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Crée ou modifie une promotion. Elle ne peut pas rendre une offre gratuite, et un code promo ne
 * sert qu'à une promotion à la fois. Une promotion finie ou arrêtée ne se modifie plus : elle
 * reste dans l'historique. Chaque offre visée garde la trace dans son historique.
 */
final readonly class SavePromotion
{
    public const int NAME_MAX = 60;

    public function __construct(
        private RecordOfferEvent $history,
        private BranchToday $today,
        private Branches $branches,
        private Settings $settings,
    ) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(PromotionInput $input, ?OfferPromotion $promotion = null, ?int $by = null): OfferPromotion
    {
        if ($promotion !== null && ! in_array($promotion->stateOn($this->today->day()), [PromotionState::Scheduled, PromotionState::Running, PromotionState::Exhausted], true)) {
            throw InvalidOffer::because('promo_closed', 'promotion');
        }

        $locale = (string) config('app.locale');
        $name = TranslatableText::of(array_filter(array_map(fn (string $v): string => mb_substr(trim($v), 0, self::NAME_MAX), $input->name), fn (string $v): bool => $v !== ''));
        if (trim($name->in($locale)) === '') {
            throw InvalidOffer::because('promo_name_required', 'name');
        }

        $durations = $this->durations($input->durations);
        $branchIds = array_values(array_unique(array_intersect($input->branchIds, $this->branches->activeIds())));
        sort($branchIds);
        if ($branchIds === []) {
            throw InvalidOffer::because('promo_branches_required', 'branches');
        }
        // Les nouveaux clients se vérifient sur la fiche, au comptoir : en ligne, la personne n'en a pas encore.
        $onSite = $input->onSite && $input->audience !== PromotionAudience::NewClients;
        if (! $input->atDesk && ! $onSite) {
            throw InvalidOffer::because($input->onSite ? 'promo_new_online' : 'promo_channels_required', 'channels');
        }

        [$percent, $amount] = $this->discount($input, $durations, $branchIds);
        [$from, $to] = $this->dates($input, $promotion);
        $code = $this->code($input->code, $from, $to, $promotion);
        if ($input->maxUses !== null && $input->maxUses < 1) {
            throw InvalidOffer::because('promo_limit', 'limit');
        }

        return DB::transaction(function () use ($input, $promotion, $by, $name, $durations, $branchIds, $percent, $amount, $from, $to, $code, $onSite): OfferPromotion {
            $before = $promotion?->durations()->get() ?? collect();
            $promotion ??= new OfferPromotion(['created_by' => $by]);
            $promotion->fill([
                'name' => $name,
                'discount_kind' => $input->discount,
                'percent' => $percent,
                'amount_minor' => $amount?->amountMinor,
                'currency' => $amount?->currency->code,
                'starts_on' => $from,
                'ends_on' => $to,
                'audience' => $input->audience,
                'at_desk' => $input->atDesk,
                'on_site' => $onSite,
                'code' => $code,
                'max_uses' => $input->maxUses,
                'updated_by' => $by,
            ]);
            $added = ! $promotion->exists;
            $changed = $added || $promotion->isDirty();
            $promotion->save();

            $ids = array_map(fn (OfferDuration $d): int => $d->id, $durations);
            $sync = $promotion->durations()->sync($ids);
            $changed = $changed || $sync['attached'] !== [] || $sync['detached'] !== [];
            $have = $promotion->branches()->pluck('branch_id')->map(fn (mixed $id): int => (int) $id)->all();
            if (array_values(array_diff($have, $branchIds)) !== [] || array_values(array_diff($branchIds, $have)) !== []) {
                $promotion->branches()->whereNotIn('branch_id', $branchIds)->delete();
                foreach (array_diff($branchIds, $have) as $branchId) {
                    OfferPromotionBranch::query()->create(['offer_promotion_id' => $promotion->id, 'branch_id' => $branchId]);
                }
                $changed = true;
            }

            if ($changed) {
                // Une offre retirée de la promotion le dit aussi dans son historique.
                $offers = [];
                foreach ([...$before->all(), ...$durations] as $duration) {
                    $offers[$duration->offer_id] ??= [];
                }
                foreach ($durations as $duration) {
                    $offers[$duration->offer_id][] = $duration->code;
                }
                foreach ($offers as $offerId => $codes) {
                    $this->history->handle($offerId, $added ? OfferEventKind::PromotionAdded : OfferEventKind::PromotionChanged, OfferHistoryData::promotion($promotion, $codes), $by);
                }
            }

            return $promotion->refresh()->load(['durations', 'branches']);
        });
    }

    /**
     * @param  list<string>  $publicIds
     * @return list<OfferDuration>
     */
    private function durations(array $publicIds): array
    {
        $publicIds = array_values(array_unique($publicIds));
        if ($publicIds === []) {
            throw InvalidOffer::because('promo_prices_required', 'durations');
        }
        $found = OfferDuration::query()->whereIn('public_id', $publicIds)->with('offer')->get();
        if ($found->count() !== count($publicIds)) {
            throw InvalidOffer::because('duration_unknown', 'durations');
        }
        foreach ($found as $duration) {
            if ($duration->offer->trashed()) {
                throw InvalidOffer::because('promo_archived', 'durations', ['name' => $duration->offer->name->in()]);
            }
            if ($duration->offer->kind === OfferKind::Trial) {
                throw InvalidOffer::because('promo_trial', 'durations');
            }
        }

        return array_values($found->sortBy(fn (OfferDuration $d): string => sprintf('%05d-%05d', $d->offer_id, $d->sort_order))->all());
    }

    /**
     * La remise ne rend jamais une offre gratuite : un montant reste sous le prix le plus bas visé.
     *
     * @param  list<OfferDuration>  $durations
     * @param  list<int>  $branchIds
     * @return array{0: int|null, 1: Money|null}
     */
    private function discount(PromotionInput $input, array $durations, array $branchIds): array
    {
        $value = str_replace([' ', "\u{00A0}", "\u{202F}", '%'], '', trim($input->value));
        if ($input->discount === PromotionDiscount::Percent) {
            if (preg_match('/^\d{1,3}$/', $value) !== 1 || (int) $value < 1) {
                throw InvalidOffer::because('promo_percent', 'value');
            }
            if ((int) $value >= 100) {
                throw InvalidOffer::because('promo_free', 'value');
            }

            return [(int) $value, null];
        }

        $currency = (string) $this->settings->get('organization.currency');
        try {
            $amount = Money::fromDecimal($value, $currency);
        } catch (InvalidArgumentException) {
            throw InvalidOffer::because('promo_amount', 'value');
        }
        if (! $amount->isPositive()) {
            throw InvalidOffer::because('promo_amount', 'value');
        }
        $lowest = null;
        $days = $this->today->days();
        $prices = OfferPrice::query()->withoutGlobalScope('branch')
            ->whereIn('offer_duration_id', array_map(fn (OfferDuration $d): int => $d->id, $durations))
            ->whereIn('branch_id', $branchIds)
            ->where('is_available', true)
            ->get();
        foreach ($prices as $price) {
            $now = $price->priceOn($days[$price->branch_id] ?? $this->today->day($price->branch_id));
            if ($now->currency->code === $currency && ($lowest === null || $now->lessThan($lowest))) {
                $lowest = $now;
            }
        }
        if ($lowest !== null && ! $amount->lessThan($lowest)) {
            throw InvalidOffer::because('promo_amount_too_high', 'value', ['price' => $lowest->format((string) config('app.locale'))]);
        }

        return [null, $amount];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function dates(PromotionInput $input, ?OfferPromotion $promotion): array
    {
        $from = $this->day($input->startsOn);
        $to = $this->day($input->endsOn);
        if ($from === null || $to === null) {
            throw InvalidOffer::because('promo_dates', 'dates');
        }
        if ($to < $from) {
            throw InvalidOffer::because('promo_dates_order', 'dates');
        }
        // Une promotion ne naît pas déjà finie ; une promotion en cours peut finir aujourd'hui.
        if ($to < $this->today->day() && ($promotion === null || $promotion->ends_on->toDateString() !== $to)) {
            throw InvalidOffer::because('promo_ended', 'dates');
        }

        return [$from, $to];
    }

    private function day(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $day !== null && $day->toDateString() === $value ? $value : null;
    }

    /**
     * Un code lisible (lettres, chiffres, tiret), en majuscules, qui ne sert pas à une autre
     * promotion sur les mêmes jours.
     */
    private function code(?string $code, string $from, string $to, ?OfferPromotion $promotion): ?string
    {
        $code = mb_strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }
        if (preg_match('/^[A-Z0-9][A-Z0-9-]{2,29}$/', $code) !== 1) {
            throw InvalidOffer::because('promo_code_format', 'code');
        }
        $taken = OfferPromotion::query()
            ->where('code', $code)
            ->whereNull('stopped_at')
            ->whereDate('starts_on', '<=', $to)
            ->whereDate('ends_on', '>=', $from)
            ->when($promotion !== null, fn ($q) => $q->whereKeyNot($promotion?->id))
            ->exists();
        if ($taken) {
            throw InvalidOffer::because('promo_code_taken', 'code', ['code' => $code]);
        }

        return $code;
    }
}
