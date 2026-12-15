<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Presenters\PriceRow;
use App\Support\I18n\Translate;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * La liste des offres en cartes : familles, durées et prix dans une succursale, équivalent par
 * mois et économie par rapport au mois. Le catalogue d'une salle tient en quelques dizaines
 * d'offres : tout est lu en une fois, la recherche se fait ici, accents compris.
 */
final readonly class CatalogOverview
{
    public const array FILTERS = ['all', 'membership', 'pass', 'single', 'trial', 'draft', 'archived'];

    public function __construct(
        private BranchToday $today,
        private OfferFigures $figures,
        private BestPrice $best,
        private PromotionBoard $promotions,
    ) {}

    /**
     * @return array{
     *     chips: list<array{key: string, label: string, count: int}>,
     *     cards: list<array<string, mixed>>,
     *     total: int,
     * }
     */
    public function handle(string $filter, string $search, ?int $branchId, string $locale, bool $onSaleOnly = false): array
    {
        $offers = Offer::withTrashed()
            ->with(['durations', 'rates', 'prices' => fn ($q) => $q->withoutGlobalScope('branch')])
            ->orderBy('sort_order')->orderBy('code')
            ->get();
        // Qui ne peut que consulter (le gérant) ne voit que ce qui se vend : ni brouillons ni archives.
        if ($onSaleOnly) {
            $offers = $offers->whereNull('deleted_at')->where('status', OfferStatus::OnSale);
            $filter = in_array($filter, ['draft', 'archived'], true) ? 'all' : $filter;
        }

        $live = $offers->whereNull('deleted_at');
        $counts = ['all' => $live->count()];
        foreach (OfferKind::cases() as $kind) {
            $counts[$kind->value] = $live->where('kind', $kind)->count();
        }
        $counts['draft'] = $live->where('status', OfferStatus::Draft)->count();
        $counts['archived'] = $offers->count() - $live->count();

        $chips = [];
        foreach (self::FILTERS as $key) {
            if ($key === 'all' || $counts[$key] > 0 || $key === $filter) {
                $chips[] = ['key' => $key, 'label' => Translate::text('catalog::catalog.list.filters.'.$key, [], $locale), 'count' => $counts[$key]];
            }
        }

        $shown = match ($filter) {
            'archived' => $offers->whereNotNull('deleted_at'),
            'draft' => $live->where('status', OfferStatus::Draft),
            'all' => $live,
            default => $live->where('kind', OfferKind::from($filter)),
        };
        $needle = $this->fold($search);
        if ($needle !== '') {
            $shown = $shown->filter(fn (Offer $offer): bool => $this->matches($offer, $needle));
        }

        $day = $branchId !== null ? $this->today->day($branchId) : null;
        $conventions = $shown->contains(fn (Offer $o): bool => $o->convention_id !== null || $o->rates->isNotEmpty()) ? $this->best->conventionNames() : [];
        $figures = $this->figures->handle($shown->pluck('public_id', 'id')->all(), $branchId !== null ? [$branchId] : []);
        $promotions = $this->promotions->shown(array_values($shown->flatMap(fn (Offer $o) => $o->durations->pluck('id'))->map(fn (mixed $id): int => (int) $id)->all()));

        return [
            'chips' => $chips,
            'cards' => array_values($shown->map(fn (Offer $offer): array => [
                ...$this->card($offer, $branchId, $day, $conventions, $promotions, $locale),
                'figures' => isset($figures[$offer->public_id]) ? [
                    'active' => $figures[$offer->public_id]['usage']->active,
                    'sales' => $figures[$offer->public_id]['sales']->count,
                ] : null,
            ])->all()),
            'total' => $counts['all'],
        ];
    }

    /**
     * Les offres non archivées dans l'ordre du site et de la caisse, pour le panneau « Ordre ».
     *
     * @return list<array{publicId: string, name: string, kind: string, icon: string, family: string, draft: bool, counterOnly: bool}>
     */
    public function order(string $locale): array
    {
        return array_values(Offer::query()->orderBy('sort_order')->orderBy('code')->get()
            ->map(fn (Offer $offer): array => [
                'publicId' => $offer->public_id,
                'name' => $offer->name->in($locale),
                'kind' => $offer->kind->value,
                'icon' => $offer->kind->icon(),
                'family' => OfferTerms::kind($offer->kind, $locale),
                'draft' => $offer->status === OfferStatus::Draft,
                'counterOnly' => ! $offer->is_public || $offer->convention_id !== null,
            ])->all());
    }

    /**
     * @param  array<int, string>  $conventions
     * @param  Collection<int, OfferPromotion>  $promotions
     * @return array<string, mixed>
     */
    private function card(Offer $offer, ?int $branchId, ?string $day, array $conventions, Collection $promotions, string $locale): array
    {
        /** @var array<int, OfferPrice> $prices */
        $prices = [];
        foreach ($offer->prices as $price) {
            if ($price->branch_id === $branchId && $price->offer_duration_id !== null) {
                $prices[$price->offer_duration_id] = $price;
            }
        }

        $day ??= now()->toDateString();
        // Prix d'un mois de cette offre dans la succursale : la base de l'économie affichée.
        $oneMonth = null;
        foreach ($offer->durations as $duration) {
            if (OfferTerms::months($duration->duration_value, $duration->duration_unit) === 1 && isset($prices[$duration->id])) {
                $oneMonth = $prices[$duration->id]->priceOn($day);
            }
        }

        $rows = [];
        $sold = false;
        $promoBadge = null;
        foreach ($offer->durations as $duration) {
            $price = $prices[$duration->id] ?? null;
            $available = $price !== null && $price->is_available;
            $sold = $sold || $available;
            $now = $available ? $price->priceOn($day) : null;
            $promo = $now !== null && $branchId !== null && $offer->deleted_at === null ? $this->promotions->discounted($promotions, $duration->id, $branchId, $day, $now, $locale) : null;
            $row = PriceRow::present($offer, $duration, $promo['price'] ?? $now, $oneMonth, $locale);
            if ($promo !== null) {
                // Prix barré et prix promotionnel : l'économie par durée s'efface derrière la promotion.
                $row['saving'] = 0;
                $promoBadge ??= $promo['label'];
            }
            $rows[] = [
                ...$row,
                'was' => $promo !== null ? $now->format($locale) : null,
                'next' => $available && $price->hasPendingAfter($day) ? Translate::text('catalog::catalog.list.next_price', [
                    'date' => OfferTerms::day((string) $price->next_from?->toDateString(), $locale),
                    'price' => $price->nextPrice()?->format($locale) ?? '',
                ], $locale) : null,
            ];
        }

        $status = match (true) {
            $offer->deleted_at !== null => 'archived',
            $offer->status === OfferStatus::Draft => 'draft',
            $branchId !== null && ! $sold => 'not_here',
            default => 'on_sale',
        };

        $badges = [];
        if ($promoBadge !== null) {
            $badges[] = $promoBadge;
        }
        if ($offer->convention_id !== null) {
            $badges[] = Translate::text('catalog::catalog.badges.reserved', ['name' => $conventions[$offer->convention_id] ?? Translate::text('catalog::catalog.rates.convention_ended', [], $locale)], $locale);
        } elseif (! $offer->is_public) {
            $badges[] = Translate::text('catalog::catalog.badges.counter_only', [], $locale);
        }
        if ($offer->rates->isNotEmpty()) {
            $badges[] = Translate::text('catalog::catalog.badges.rates', ['list' => implode(', ', $offer->rates->map(fn ($r): string => $this->best->name($r, $conventions, $locale))->all())], $locale);
        }
        if ($offer->kind === OfferKind::Trial) {
            $badges[] = Translate::text('catalog::catalog.badges.once', [], $locale);
        }
        if ($offer->kind->canPause() && ! $offer->allow_pause) {
            $badges[] = Translate::text('catalog::catalog.badges.no_pause', [], $locale);
        }

        return [
            'publicId' => $offer->public_id,
            'name' => $offer->name->in($locale),
            'code' => $offer->code,
            'locked' => $offer->isLocked(),
            'kind' => $offer->kind->value,
            'icon' => $offer->kind->icon(),
            'family' => OfferTerms::kind($offer->kind, $locale),
            'access' => Translate::text($offer->all_branches_access ? 'catalog::catalog.list.access_all' : 'catalog::catalog.list.access_one', [], $locale),
            'status' => $status,
            'statusLabel' => Translate::text('catalog::catalog.status.'.$status, [], $locale),
            'rows' => $rows,
            'badges' => $badges,
            'archived' => $offer->deleted_at !== null,
            'draft' => $offer->status === OfferStatus::Draft,
            // Un brouillon sans aucun prix (catalogue de départ) : on met les prix avant de vendre.
            'priced' => $offer->prices->contains(fn (OfferPrice $price): bool => $price->is_available),
        ];
    }

    private function matches(Offer $offer, string $needle): bool
    {
        $haystack = [$offer->code, ...array_values($offer->name->values)];
        foreach ($offer->durations as $duration) {
            $haystack[] = $duration->code;
        }
        foreach ($haystack as $text) {
            if (str_contains($this->fold($text), $needle)) {
                return true;
            }
        }

        return false;
    }

    private function fold(string $text): string
    {
        return Str::lower(Str::ascii(trim($text)));
    }
}
