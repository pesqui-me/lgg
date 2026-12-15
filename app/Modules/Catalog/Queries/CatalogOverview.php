<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Support\Str;

/**
 * La liste des offres en cartes : familles, durées et prix dans une succursale, équivalent par
 * mois et économie par rapport au mois. Le catalogue d'une salle tient en quelques dizaines
 * d'offres : tout est lu en une fois, la recherche se fait ici, accents compris.
 */
final readonly class CatalogOverview
{
    public const array FILTERS = ['all', 'membership', 'pass', 'single', 'trial', 'draft', 'archived'];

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
            ->with(['durations', 'prices' => fn ($q) => $q->withoutGlobalScope('branch')])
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

        return [
            'chips' => $chips,
            'cards' => array_values($shown->map(fn (Offer $offer): array => $this->card($offer, $branchId, $locale))->all()),
            'total' => $counts['all'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Offer $offer, ?int $branchId, string $locale): array
    {
        /** @var array<int, OfferPrice> $prices */
        $prices = [];
        foreach ($offer->prices as $price) {
            if ($price->branch_id === $branchId && $price->offer_duration_id !== null) {
                $prices[$price->offer_duration_id] = $price;
            }
        }

        // Prix d'un mois de cette offre dans la succursale : la base de l'économie affichée.
        $oneMonth = null;
        foreach ($offer->durations as $duration) {
            if (OfferTerms::months($duration->duration_value, $duration->duration_unit) === 1 && isset($prices[$duration->id])) {
                $oneMonth = $prices[$duration->id]->price;
            }
        }

        $rows = [];
        $sold = false;
        foreach ($offer->durations as $duration) {
            $price = $prices[$duration->id] ?? null;
            $available = $price !== null && $price->is_available;
            $sold = $sold || $available;
            $rows[] = $this->row($offer, $duration, $available ? $price->price : null, $oneMonth, $locale);
        }

        $status = match (true) {
            $offer->deleted_at !== null => 'archived',
            $offer->status === OfferStatus::Draft => 'draft',
            $branchId !== null && ! $sold => 'not_here',
            default => 'on_sale',
        };

        $badges = [];
        if (! $offer->is_public) {
            $badges[] = Translate::text('catalog::catalog.badges.counter_only', [], $locale);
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
        ];
    }

    /**
     * @return array{label: string, code: string, price: string|null, perMonth: string|null, saving: int}
     */
    private function row(Offer $offer, OfferDuration $duration, ?Money $price, ?Money $oneMonth, string $locale): array
    {
        $label = OfferTerms::durationLabel($offer->kind, $duration->duration_value, $duration->duration_unit, $duration->sessions, $locale);
        if ($label === '') {
            $label = Translate::text('catalog::catalog.list.single_row', [], $locale);
        }

        $perMonth = null;
        $saving = 0;
        $months = OfferTerms::months($duration->duration_value, $duration->duration_unit);
        if ($price !== null && $offer->kind === OfferKind::Membership && $months !== null && $months > 1) {
            $monthly = OfferTerms::perMonth($price, $months);
            $perMonth = Translate::text('catalog::catalog.list.per_month', ['amount' => $monthly->format($locale)], $locale);
            $saving = $oneMonth !== null ? OfferTerms::saving($monthly, $oneMonth) : 0;
        }
        if ($price !== null && $offer->kind === OfferKind::Pass && $duration->sessions !== null && $duration->sessions > 1) {
            $each = Money::of(intdiv(2 * $price->amountMinor + $duration->sessions, 2 * $duration->sessions), $price->currency);
            $perMonth = Translate::text('catalog::catalog.list.per_session', ['amount' => $each->format($locale)], $locale);
        }

        return [
            'label' => $label,
            'code' => $duration->code,
            'price' => $price?->format($locale),
            'perMonth' => $perMonth,
            'saving' => $saving,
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
