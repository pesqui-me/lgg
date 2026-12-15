<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Enums\PromotionState;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Presenters\PriceRow;
use App\Modules\Catalog\Presenters\PromotionTerms;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Les promotions telles que la direction les lit : en tête de la liste des offres, sur la page
 * d'une offre, et en prix barré dans les grilles. L'état se calcule chaque fois.
 */
final readonly class PromotionBoard
{
    public function __construct(private BranchToday $today) {}

    /**
     * Les promotions à venir ou en cours, puis le nombre de promotions finies.
     *
     * @return array{rows: list<array<string, mixed>>, past: int}
     */
    public function live(string $locale): array
    {
        $day = $this->today->day();
        $live = $this->query()->whereNull('stopped_at')->whereDate('ends_on', '>=', $day)->orderBy('starts_on')->orderBy('id')->get();

        return [
            'rows' => array_values($live->map(fn (OfferPromotion $p): array => $this->row($p, $day, $locale))->all()),
            'past' => OfferPromotion::query()->count() - $live->count(),
        ];
    }

    /**
     * Toutes les promotions : en cours et à venir d'abord, puis les finies, de la plus récente.
     *
     * @return list<array<string, mixed>>
     */
    public function all(string $locale): array
    {
        $day = $this->today->day();
        $rows = $this->query()->orderByDesc('ends_on')->orderByDesc('id')->get()
            ->map(fn (OfferPromotion $p): array => $this->row($p, $day, $locale));
        $order = [PromotionState::Running->value => 0, PromotionState::Exhausted->value => 1, PromotionState::Scheduled->value => 2];

        return array_values($rows->sortBy(fn (array $r): int => $order[$r['state']] ?? 3)->all());
    }

    /**
     * Les promotions qui visent cette offre, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public function forOffer(Offer $offer, string $locale, int $limit = 6): array
    {
        $day = $this->today->day();
        $promotions = $this->query()
            ->whereHas('durations', fn (Builder $q) => $q->where('offer_durations.offer_id', $offer->id))
            ->orderByDesc('ends_on')->orderByDesc('id')
            ->limit($limit)
            ->get();

        return array_values($promotions->map(fn (OfferPromotion $p): array => $this->row($p, $day, $locale, $offer))->all());
    }

    /**
     * Les promotions sans code qui baissent un prix aujourd'hui quelque part : la grille des prix
     * les montre barrés. Un code promo reste discret, il ne s'affiche pas.
     *
     * @param  list<int>  $durationIds
     * @return Collection<int, OfferPromotion>
     */
    public function shown(array $durationIds): Collection
    {
        $days = $this->today->days();
        if ($durationIds === [] || $days === []) {
            return new Collection;
        }

        return OfferPromotion::query()
            ->whereNull('stopped_at')
            ->whereNull('code')
            ->whereDate('starts_on', '<=', max($days))
            ->whereDate('ends_on', '>=', min($days))
            ->whereHas('durations', fn (Builder $q) => $q->whereIn('offer_durations.id', $durationIds))
            ->with(['durations:id', 'branches'])
            ->withCount('uses')
            ->get()
            ->toBase();
    }

    /**
     * La plus forte des promotions en cours sur ce prix, ce jour-là dans cette succursale.
     *
     * @param  Collection<int, OfferPromotion>  $promotions
     * @return array{price: Money, name: string, label: string}|null
     */
    public function discounted(Collection $promotions, int $durationId, int $branchId, string $day, Money $price, string $locale): ?array
    {
        $best = null;
        foreach ($promotions as $promotion) {
            if ($promotion->stateOn($day, (int) $promotion->uses_count) !== PromotionState::Running
                || ! $promotion->durations->contains('id', $durationId)
                || ! in_array($branchId, $promotion->branchIds(), true)) {
                continue;
            }
            $new = $promotion->apply($price);
            if ($new !== null && ($best === null || $new->lessThan($best['price']))) {
                $best = ['price' => $new, 'name' => $promotion->name->in($locale), 'label' => PromotionTerms::label($promotion, $locale)];
            }
        }

        return $best;
    }

    /**
     * @return Builder<OfferPromotion>
     */
    private function query(): Builder
    {
        return OfferPromotion::query()->with(['durations.offer'])->withCount('uses');
    }

    /**
     * « −20 % · Illimité 3 mois, 6 mois · jusqu'au 31 déc. · 14 ventes ».
     *
     * @return array{publicId: string, name: string, state: string, stateLabel: string, tone: string, discount: string, scope: string, when: string, uses: string, code: string|null, line: string}
     */
    public function row(OfferPromotion $promotion, string $day, string $locale, ?Offer $offer = null): array
    {
        $used = (int) $promotion->uses_count;
        $state = $promotion->stateOn($day, $used);
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.promotions.'.$key, $replace, $locale);

        /** @var array<int, array{offer: Offer, labels: list<string>}> $groups */
        $groups = [];
        foreach ($promotion->durations->sortBy(fn (OfferDuration $d): string => sprintf('%05d-%05d', $d->offer->sort_order, $d->sort_order)) as $duration) {
            if ($offer !== null && $duration->offer_id !== $offer->id) {
                continue;
            }
            $groups[$duration->offer_id] ??= ['offer' => $duration->offer, 'labels' => []];
            $groups[$duration->offer_id]['labels'][] = PriceRow::label($duration->offer, $duration, $locale);
        }
        $scope = implode(' ; ', array_map(
            fn (array $g): string => $offer !== null ? implode(', ', $g['labels']) : $g['offer']->name->in($locale).' '.implode(', ', $g['labels']),
            array_values($groups),
        ));

        $from = $promotion->starts_on->toDateString();
        $to = $promotion->ends_on->toDateString();
        $when = match ($state) {
            PromotionState::Running, PromotionState::Exhausted => PromotionTerms::until($to, $locale),
            PromotionState::Stopped => $t('stopped_on', ['day' => OfferTerms::day((string) $promotion->stopped_at?->toDateString(), $locale)]),
            default => PromotionTerms::period($from, $to, $locale),
        };
        $uses = $promotion->max_uses !== null
            ? trans_choice('catalog::catalog.promotions.uses_of', $used, ['count' => $used, 'max' => $promotion->max_uses], $locale)
            : trans_choice('catalog::catalog.promotions.uses', $used, ['count' => $used], $locale);
        $discount = PromotionTerms::discountOf($promotion, $locale);

        return [
            'publicId' => $promotion->public_id,
            'name' => $promotion->name->in($locale),
            'state' => $state->value,
            'stateLabel' => $t('states.'.$state->value),
            'tone' => $state->tone(),
            'discount' => $discount,
            'scope' => $scope,
            'when' => $when,
            'uses' => $uses,
            'code' => $promotion->code,
            'line' => implode(' · ', array_filter([$discount, $scope, $promotion->waives_fee ? $t('sum_fee') : null, $when, $state === PromotionState::Scheduled ? null : $uses], fn (?string $s): bool => $s !== null && $s !== '')),
        ];
    }
}
