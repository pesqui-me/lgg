<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Data\OfferAccess;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferEvent;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Presenters\PriceRow;
use App\Modules\Catalog\Presenters\PromotionTerms;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\ClientEligibility;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * Tout ce que montre la page d'une offre : en-tête, chiffres, grille des prix (avec les prix
 * programmés), règles et historique. La direction voit toutes les succursales ; un gérant, la sienne.
 */
final readonly class OfferSheet
{
    public function __construct(
        private OfferFigures $figures,
        private Branches $branches,
        private BranchToday $today,
        private StaffDirectory $staff,
        private BestPrice $best,
        private PromotionBoard $promotions,
        private RegistrationFees $fees,
    ) {}

    /**
     * @param  list<int>  $branchIds  succursales regardées
     * @return array<string, mixed>
     */
    public function handle(Offer $offer, array $branchIds, string $locale): array
    {
        $offer->load([
            'durations',
            'prices' => fn ($q) => $q->withoutGlobalScope('branch')->whereIn('branch_id', $branchIds),
            'rates.prices',
        ]);
        $names = $this->branches->names();
        $days = $this->today->days();
        $conventions = $this->best->conventionNames();

        $sold = array_values(array_unique($offer->prices->pluck('branch_id')->all()));
        $columns = array_values(array_filter($branchIds, fn (int $id): bool => in_array($id, $sold, true)));
        if ($columns === []) {
            $columns = $branchIds;
        }

        return [
            'offer' => $this->header($offer, $locale),
            'figures' => $this->figureTiles($offer, $branchIds, $names, $locale),
            'columns' => array_map(fn (int $id): array => ['id' => $id, 'name' => $names[$id] ?? '#'.$id], $columns),
            ...$this->grid($offer, $columns, $days, $names, $locale),
            'promotions' => $this->promotions->forOffer($offer, $locale),
            'schedules' => $this->schedules($offer, $days, $names, $locale),
            'rates' => $this->rates($offer, $days, $conventions, $locale),
            'reservedTo' => $offer->convention_id !== null ? ($conventions[$offer->convention_id] ?? Translate::text('catalog::catalog.rates.convention_ended', [], $locale)) : '',
            'rules' => $this->rules($offer, $sold, $names, $conventions, $locale),
            'history' => $this->history($offer, $names, $locale),
        ];
    }

    /**
     * Ce que le tiroir « Changer le prix » propose : les durées et leur prix du jour par succursale.
     *
     * @param  list<int>  $branchIds
     * @return list<array{publicId: string, label: string, prices: array<int, int>, currency: string}>
     */
    public function changeRows(Offer $offer, array $branchIds): array
    {
        $offer->load(['durations', 'prices' => fn ($q) => $q->withoutGlobalScope('branch')->whereIn('branch_id', $branchIds)]);
        $days = $this->today->days();
        $rows = [];
        foreach ($offer->durations as $duration) {
            $prices = [];
            $currency = '';
            foreach ($offer->prices->where('offer_duration_id', $duration->id) as $price) {
                $prices[$price->branch_id] = $price->priceOn($days[$price->branch_id] ?? $this->today->day($price->branch_id))->amountMinor;
                $currency = $price->currency;
            }
            if ($prices !== []) {
                $rows[] = ['publicId' => $duration->public_id, 'label' => PriceRow::label($offer, $duration, app()->getLocale()), 'prices' => $prices, 'currency' => $currency];
            }
        }

        return $rows;
    }

    /**
     * Ce que le tiroir d'un tarif réservé propose : chaque durée, son prix public du jour (le plus
     * bas et le plus haut des succursales) et le prix réservé déjà saisi.
     *
     * @param  list<int>  $branchIds
     * @return list<array{publicId: string, label: string, public: string, publicMin: int|null, amount: string}>
     */
    public function rateRows(Offer $offer, ?OfferRate $rate, array $branchIds, string $locale): array
    {
        $offer->load(['durations', 'prices' => fn ($q) => $q->withoutGlobalScope('branch')->whereIn('branch_id', $branchIds)]);
        $rate?->load('prices');
        $days = $this->today->days();
        $rows = [];
        foreach ($offer->durations as $duration) {
            $public = [];
            foreach ($offer->prices->where('offer_duration_id', $duration->id) as $price) {
                $public[] = $price->priceOn($days[$price->branch_id] ?? $this->today->day($price->branch_id));
            }
            usort($public, fn (Money $a, Money $b): int => $a->compareTo($b));
            $low = $public[0] ?? null;
            $high = $public !== [] ? $public[count($public) - 1] : null;
            $own = $rate?->prices->firstWhere('offer_duration_id', $duration->id);
            $rows[] = [
                'publicId' => $duration->public_id,
                'label' => PriceRow::label($offer, $duration, $locale),
                'public' => match (true) {
                    $low === null || $high === null => Translate::text('catalog::catalog.rates.public_none', [], $locale),
                    $low->equals($high) => Translate::text('catalog::catalog.rates.public_price', ['price' => $low->format($locale)], $locale),
                    default => Translate::text('catalog::catalog.rates.public_range', ['low' => $low->format($locale), 'high' => $high->format($locale)], $locale),
                },
                'publicMin' => $low?->amountMinor,
                'amount' => $own !== null ? $own->price->toDecimalString() : '',
            ];
        }

        return $rows;
    }

    /**
     * Les tarifs réservés de l'offre, tels que la page les montre.
     *
     * @param  array<int, string>  $days
     * @param  array<int, string>  $conventions
     * @return list<array{publicId: string, audience: string, icon: string, name: string, sub: string, prices: list<array{label: string, price: string}>, warning: string}>
     */
    private function rates(Offer $offer, array $days, array $conventions, string $locale): array
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.rates.'.$key, $replace, $locale);
        $members = app()->bound(ClientEligibility::class) ? app(ClientEligibility::class)->conventions() : [];
        $proofs = app()->bound(ClientEligibility::class) ? app(ClientEligibility::class)->proofKinds() : [];
        $out = [];
        foreach ($offer->rates as $rate) {
            $prices = [];
            $dearer = [];
            foreach ($offer->durations as $duration) {
                $row = $rate->prices->firstWhere('offer_duration_id', $duration->id);
                if ($row === null) {
                    continue;
                }
                $label = PriceRow::label($offer, $duration, $locale);
                $prices[] = ['label' => $label, 'price' => $row->price->format($locale)];
                foreach ($offer->prices->where('offer_duration_id', $duration->id) as $price) {
                    if (! $row->price->lessThan($price->priceOn($days[$price->branch_id] ?? $this->today->day($price->branch_id)))) {
                        $dearer[$label] = $label;
                    }
                }
            }
            $convention = $rate->audience === RateAudience::Convention;
            $count = $convention ? ($members[(int) $rate->convention_id]['members'] ?? null) : null;
            $out[] = [
                'publicId' => $rate->public_id,
                'audience' => $rate->audience->value,
                'icon' => $convention ? 'shield' : ($rate->proof_kind === 'student_card' ? 'graduation-cap' : 'id-card'),
                'name' => $this->best->name($rate, $conventions, $locale),
                'sub' => match (true) {
                    $convention && $count === null => $t('sub_convention_ended'),
                    $convention => trans_choice('catalog::catalog.rates.sub_convention', (int) $count, ['count' => $count], $locale),
                    default => $t('sub_proof', ['proof' => $proofs[(string) $rate->proof_kind] ?? (string) $rate->proof_kind]),
                },
                'prices' => $prices,
                'warning' => $dearer !== [] ? $t('dearer', ['list' => implode(', ', $dearer)]) : '',
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function header(Offer $offer, string $locale): array
    {
        $status = match (true) {
            $offer->trashed() => 'archived',
            $offer->status === OfferStatus::Draft => 'draft',
            default => 'on_sale',
        };
        $lockedOn = $offer->isLocked()
            ? OfferEvent::query()->where('offer_id', $offer->id)->where('kind', OfferEventKind::CodeLocked)->value('created_at')
            : null;

        return [
            'publicId' => $offer->public_id,
            'name' => $offer->name->in($locale),
            'kind' => $offer->kind->value,
            'icon' => $offer->kind->icon(),
            'family' => OfferTerms::kind($offer->kind, $locale),
            'status' => $status,
            'statusLabel' => Translate::text('catalog::catalog.status.'.$status, [], $locale),
            'code' => $offer->code,
            'locked' => $offer->isLocked(),
            'codeText' => match (true) {
                $lockedOn !== null => Translate::text('catalog::catalog.page.code_locked_on', ['date' => OfferTerms::longDay(CarbonImmutable::parse($lockedOn)->toDateString(), $locale)], $locale),
                $offer->isLocked() => Translate::text('catalog::catalog.page.code_locked', [], $locale),
                default => Translate::text('catalog::catalog.page.code_free', [], $locale),
            },
            'archived' => $offer->trashed(),
            'draft' => $offer->status === OfferStatus::Draft,
            // Un brouillon sans aucun prix (catalogue de départ) : « Mettre les prix » avant « Mettre en vente ».
            'priced' => OfferPrice::query()->withoutGlobalScope('branch')->where('offer_id', $offer->id)->where('is_available', true)->exists(),
        ];
    }

    /**
     * @param  list<int>  $branchIds
     * @param  array<int, string>  $names
     * @return array{tiles: list<array{key: string, label: string, value: string, note: string}>, active: int}
     */
    private function figureTiles(Offer $offer, array $branchIds, array $names, string $locale): array
    {
        $all = $this->figures->handle([$offer->id => $offer->public_id], $branchIds)[$offer->public_id];
        $usage = $all['usage'];
        $sales = $all['sales'];

        $split = '';
        if (count($sales->byBranch) > 1 && $sales->amountMinor > 0) {
            $byBranch = $sales->byBranch;
            arsort($byBranch);
            $parts = [];
            foreach ($byBranch as $branchId => $amount) {
                $parts[] = ($names[$branchId] ?? '#'.$branchId).' '.Number::percentage($amount * 100 / $sales->amountMinor, locale: $locale);
            }
            $split = implode(' · ', $parts);
        }
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.page.'.$key, $replace, $locale);
        // Number renvoie false si l'extension intl refuse : on garde alors le chiffre brut.
        $count = fn (int $n): string => Number::format($n, locale: $locale) ?: (string) $n;

        $sold = [
            ['key' => 'sales', 'label' => $t('fig_sales'), 'value' => $count($sales->count), 'note' => $t('fig_sales_note')],
            ['key' => 'amount', 'label' => $t('fig_amount'), 'value' => $all['amount']->format($locale), 'note' => $split !== '' ? $split : $t('fig_amount_note')],
        ];

        // Une séance finit le jour même : ni clients « actifs » ni renouvellement, mais le prix réellement payé.
        if ($offer->kind === OfferKind::Single) {
            $average = $sales->count > 0 ? Money::of(intdiv($sales->amountMinor, $sales->count), $all['amount']->currency)->format($locale) : '—';

            return [
                'active' => 0,
                'tiles' => [
                    ...$sold,
                    ['key' => 'average', 'label' => $t('fig_average'), 'value' => $average, 'note' => $t('fig_average_note')],
                ],
            ];
        }

        return [
            'active' => $usage->active,
            'tiles' => [
                ['key' => 'active', 'label' => $t('fig_active'), 'value' => $count($usage->active), 'note' => $usage->newThisMonth > 0 ? trans_choice('catalog::catalog.page.fig_active_note', $usage->newThisMonth, ['count' => $usage->newThisMonth], $locale) : ''],
                ...$sold,
                ['key' => 'renew', 'label' => $t('fig_renew'), 'value' => $usage->renewRate !== null ? (Number::percentage($usage->renewRate, locale: $locale) ?: $usage->renewRate.' %') : '—', 'note' => $usage->renewRate !== null ? $t('fig_renew_note', ['days' => OfferHolders::RENEW_WINDOW_DAYS]) : $t('fig_renew_none')],
            ],
        ];
    }

    /**
     * @param  list<int>  $columns
     * @param  array<int, string>  $days
     * @param  array<int, string>  $names
     * @return array{grid: list<array<string, mixed>>, sameEverywhere: bool, ownPrices: string}
     */
    private function grid(Offer $offer, array $columns, array $days, array $names, string $locale): array
    {
        /** @var array<int, array<int, OfferPrice>> $byDuration */
        $byDuration = [];
        foreach ($offer->prices as $price) {
            if ($price->offer_duration_id !== null) {
                $byDuration[$price->offer_duration_id][$price->branch_id] = $price;
            }
        }

        // Le prix d'un mois de chaque succursale : la base de l'économie affichée.
        $oneMonth = [];
        foreach ($offer->durations as $duration) {
            if (OfferTerms::months($duration->duration_value, $duration->duration_unit) === 1) {
                foreach ($byDuration[$duration->id] ?? [] as $branchId => $price) {
                    $oneMonth[$branchId] = $price->priceOn($days[$branchId] ?? $this->today->day($branchId));
                }
            }
        }

        $grid = [];
        $signatures = [];
        // Une promotion en cours se lit dans la grille : prix barré, prix promotionnel, son nom.
        $shown = $this->promotions->shown(array_values(array_map(fn (OfferDuration $d): int => $d->id, $offer->durations->all())));
        foreach ($offer->durations as $duration) {
            $cells = [];
            foreach ($columns as $branchId) {
                $price = $byDuration[$duration->id][$branchId] ?? null;
                $day = $days[$branchId] ?? $this->today->day($branchId);
                $now = $price?->priceOn($day);
                $per = PriceRow::per($offer, $duration, $now, $oneMonth[$branchId] ?? null, $locale);
                $promo = $now !== null && $price->is_available ? $this->promotions->discounted($shown, $duration->id, $branchId, $day, $now, $locale) : null;
                $cells[] = [
                    'price' => ($promo['price'] ?? $now)?->format($locale),
                    'promo' => $promo !== null ? ['was' => $now->format($locale), 'name' => $promo['name']] : null,
                    'per' => $promo === null ? $per['perMonth'] : null,
                    'saving' => $promo === null ? $per['saving'] : 0,
                    'next' => $price !== null && $price->hasPendingAfter($day)
                        ? Translate::text('catalog::catalog.page.next_line', ['date' => OfferTerms::day((string) $price->next_from?->toDateString(), $locale), 'price' => $price->nextPrice()?->format($locale) ?? ''], $locale)
                        : null,
                ];
                $signatures[$branchId][] = ($now->amountMinor ?? '-').'/'.($price?->hasPendingAfter($day) ? $price->next_amount_minor.'@'.$price->next_from?->toDateString() : '');
            }
            $grid[] = ['label' => PriceRow::label($offer, $duration, $locale), 'code' => $duration->code, 'cells' => $cells];
        }

        $first = $columns[0] ?? null;
        $own = [];
        foreach ($columns as $branchId) {
            if ($first !== null && $branchId !== $first && ($signatures[$branchId] ?? []) !== ($signatures[$first] ?? [])) {
                $own[] = $names[$branchId] ?? '#'.$branchId;
            }
        }

        return [
            'grid' => $grid,
            'sameEverywhere' => count($columns) > 1 && $own === [],
            'ownPrices' => $own !== [] ? Translate::text('catalog::catalog.page.own_prices', ['branches' => implode(', ', $own)], $locale) : '',
        ];
    }

    /**
     * Les nouveaux prix programmés, regroupés par jour.
     *
     * @param  array<int, string>  $days
     * @param  array<int, string>  $names
     * @return list<array{title: string, text: string}>
     */
    private function schedules(Offer $offer, array $days, array $names, string $locale): array
    {
        $pending = $offer->prices->filter(fn (OfferPrice $p): bool => $p->hasPendingAfter($days[$p->branch_id] ?? $this->today->day($p->branch_id)));
        $durations = $offer->durations->keyBy('id');
        $out = [];
        foreach ($pending->groupBy(fn (OfferPrice $p): string => (string) $p->next_from?->toDateString()) as $from => $rows) {
            $lines = [];
            foreach ($rows as $row) {
                $duration = $durations->get($row->offer_duration_id);
                if ($duration instanceof OfferDuration) {
                    $lines[] = ['code' => $duration->code, 'value' => $duration->duration_value, 'unit' => $duration->duration_unit?->value, 'sessions' => $duration->sessions, 'branch' => $row->branch_id, 'old' => $row->price->amountMinor, 'new' => $row->next_amount_minor, 'currency' => $row->currency];
                }
            }
            $branchNames = array_map(fn (int $id): string => $names[$id] ?? '#'.$id, array_values(array_unique($rows->pluck('branch_id')->all())));
            $out[] = [
                'title' => Translate::text('catalog::catalog.page.schedule_title', ['date' => OfferTerms::longDay((string) $from, $locale), 'branches' => implode(', ', $branchNames)], $locale),
                'text' => $this->lines($offer->kind, $lines, $names, $locale, withBranches: false).'. '.Translate::text('catalog::catalog.page.schedule_keep', [], $locale),
            ];
        }

        return $out;
    }

    /**
     * Les frais d'inscription des succursales où l'offre se vend : un abonnement ou un carnet les
     * fait payer au nouveau client.
     *
     * @param  list<int>  $branchIds
     * @param  array<int, string>  $names
     * @return array{label: string, value: string, note: string, settings: bool}
     */
    private function feeRule(array $branchIds, array $names, string $locale): array
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.page.'.$key, $replace, $locale);
        $fees = [];
        foreach ($branchIds as $id) {
            $fees[$id] = $this->fees->forBranch($id);
        }
        $amounts = array_values(array_unique(array_map(fn (?Money $m): string => $m?->format($locale) ?? '', $fees)));
        if (count($amounts) === 1) {
            $value = $amounts[0] !== '' ? $amounts[0] : $t('rule_fee_none');
        } else {
            $value = implode(' · ', array_map(
                fn (int $id): string => $t('rule_fee_branch', ['branch' => $names[$id] ?? '#'.$id, 'amount' => $fees[$id]?->format($locale) ?? $t('rule_fee_none_short')]),
                array_keys($fees),
            ));
        }

        return [
            'label' => $t('rule_fee'),
            'value' => $value,
            'note' => array_filter($fees) === [] ? $t('rule_fee_off_note') : $t('rule_fee_note'),
            'settings' => true,
        ];
    }

    /**
     * @param  list<int>  $sold
     * @param  array<int, string>  $names
     * @param  array<int, string>  $conventions
     * @return list<array{label: string, value: string, note: string, settings?: bool}>
     */
    private function rules(Offer $offer, array $sold, array $names, array $conventions, string $locale): array
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.page.'.$key, $replace, $locale);
        $soldNames = array_values(array_filter(array_map(fn (int $id): ?string => $names[$id] ?? null, $sold)));
        $rules = [
            ['label' => $t('rule_where_sold'), 'value' => $soldNames !== [] ? implode(', ', $soldNames) : $t('rule_where_sold_none'), 'note' => ''],
            $offer->all_branches_access
                ? ['label' => $t('rule_access'), 'value' => $t('rule_access_all'), 'note' => $t('rule_access_all_note')]
                : ['label' => $t('rule_access'), 'value' => $t('rule_access_one'), 'note' => ''],
        ];
        if ($offer->kind === OfferKind::Membership) {
            $rules[] = $offer->allow_pause
                ? ['label' => $t('rule_pause'), 'value' => $t('rule_pause_yes'), 'note' => $t('rule_pause_yes_note')]
                : ['label' => $t('rule_pause'), 'value' => $t('rule_pause_no'), 'note' => ''];
        }
        if ($offer->kind === OfferKind::Pass) {
            $sizes = $offer->durations->pluck('sessions')->filter()->map(fn (int $n): string => (string) $n)->values()->all();
            $first = $offer->durations->first();
            $rules[] = [
                'label' => $t('rule_sessions'),
                'value' => $t('rule_sessions_value', ['sizes' => implode(', ', $sizes)]),
                'note' => $first !== null && $first->duration_value !== null && $first->duration_unit !== null
                    ? $t('rule_validity_note', ['duration' => $this->length($first->duration_value, $first->duration_unit, $locale)])
                    : '',
            ];
        }
        if ($offer->kind === OfferKind::Trial) {
            $rules[] = ['label' => $t('rule_trial'), 'value' => $t('rule_trial_value'), 'note' => ''];
            $rules[] = ['label' => $t('rule_buy'), 'value' => $offer->is_public ? $t('rule_buy_both') : $t('rule_buy_counter'), 'note' => $offer->is_public ? $t('rule_buy_trial_note') : ''];
        } else {
            $rules[] = ['label' => $t('rule_buy'), 'value' => $offer->is_public ? $t('rule_buy_both') : $t('rule_buy_counter'), 'note' => ''];
            $rateNames = array_map(fn (OfferRate $r): string => $this->best->name($r, $conventions, $locale), $offer->rates->all());
            if ($offer->kind !== OfferKind::Single) {
                $rules[] = $this->feeRule($sold !== [] ? $sold : array_keys($names), $names, $locale);
            }
            $rules[] = [
                'label' => $t('rule_who'),
                'value' => $offer->convention_id !== null
                    ? $t('rule_who_convention', ['name' => $conventions[$offer->convention_id] ?? Translate::text('catalog::catalog.rates.convention_ended', [], $locale)])
                    : $t('rule_who_all'),
                'note' => $offer->convention_id !== null
                    ? $t('rule_who_convention_note')
                    : ($rateNames !== [] ? $t('rule_who_rates', ['list' => implode(', ', $rateNames)]) : ''),
            ];
        }
        $pitch = $offer->description->in($locale);
        if ($pitch !== '') {
            $rules[] = ['label' => $t('rule_pitch'), 'value' => $pitch, 'note' => ''];
        }

        return $rules;
    }

    /**
     * @param  array<int, string>  $names
     * @return list<array{date: string, text: string, who: string, tone: string}>
     */
    private function history(Offer $offer, array $names, string $locale): array
    {
        /** @var Collection<int, OfferEvent> $events */
        $events = OfferEvent::query()->where('offer_id', $offer->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $who = $this->staff->names(array_values(array_unique(array_filter($events->pluck('staff_id')->all(), fn (mixed $id): bool => is_int($id)))));
        $timezone = $this->branches->timezone($this->branches->activeIds()[0] ?? 0) ?? (string) config('app.timezone');
        $date = fn (CarbonImmutable $at): string => $at->setTimezone($timezone)->settings(['locale' => $locale])->isoFormat('D MMM YYYY');
        $h = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.history.'.$key, $replace, $locale);

        $items = [];
        foreach ($events as $event) {
            $data = $event->data ?? [];
            $text = match ($event->kind) {
                OfferEventKind::Created => ($data['status'] ?? '') === OfferStatus::Draft->value ? $h('created_draft') : $h('created'),
                OfferEventKind::Published => $h('published'),
                OfferEventKind::Updated => $this->updateText($offer->kind, $data, $names, $locale),
                OfferEventKind::PriceChanged => $h('price_changed', ['list' => $this->lines($offer->kind, $this->lineData($data), $names, $locale)]),
                OfferEventKind::PriceScheduled => $h('price_scheduled', ['date' => OfferTerms::longDay((string) ($data['from'] ?? ''), $locale), 'list' => $this->lines($offer->kind, $this->lineData($data), $names, $locale)]),
                OfferEventKind::ScheduleCancelled => $h('schedule_cancelled', ['date' => OfferTerms::longDay((string) ($data['from'] ?? ''), $locale)]),
                OfferEventKind::Archived => $h('archived'),
                OfferEventKind::Restored => $h('restored'),
                OfferEventKind::CodeLocked => $h('code_locked', ['code' => (string) ($data['code'] ?? $offer->code)]),
                OfferEventKind::RateAdded, OfferEventKind::RateChanged => $this->lineData($data) === []
                    ? $h('rate_renamed', ['name' => (string) ($data['name'] ?? '')])
                    : $h($event->kind === OfferEventKind::RateAdded ? 'rate_added' : 'rate_changed', [
                        'name' => (string) ($data['name'] ?? ''),
                        'list' => $this->lines($offer->kind, $this->lineData($data), $names, $locale, false),
                    ]),
                OfferEventKind::RateRemoved => $h('rate_removed', ['name' => (string) ($data['name'] ?? '')]),
                OfferEventKind::PromotionAdded, OfferEventKind::PromotionChanged, OfferEventKind::PromotionStopped => $this->promotionText($offer, $event->kind, $data, $locale),
                OfferEventKind::AccessChanged => $h('access_changed', [
                    'hours' => (new OfferAccess('', '', OfferAccess::slotsFrom($data['slots'] ?? null), 0))->describe($locale),
                    'visits' => is_numeric($data['visits'] ?? null) ? (int) $data['visits'] : 0,
                    'guests' => is_numeric($data['guests'] ?? null) ? (int) $data['guests'] : 0,
                ]),
                OfferEventKind::ShowcaseChanged => $h('showcase_changed', ['langs' => implode(', ', array_map(
                    fn (mixed $code): string => Translate::text('catalog::catalog.showcase.languages.'.(is_string($code) ? $code : ''), [], $locale),
                    is_array($data['locales'] ?? null) ? $data['locales'] : [],
                ))]),
            };
            $items[] = [
                'date' => $date($event->created_at),
                'text' => $text,
                'who' => $event->staff_id !== null ? ($who[$event->staff_id] ?? '') : '',
                'tone' => match ($event->kind) {
                    OfferEventKind::PriceChanged, OfferEventKind::PriceScheduled, OfferEventKind::RateAdded, OfferEventKind::RateChanged => 'brand',
                    OfferEventKind::PromotionAdded, OfferEventKind::PromotionChanged => 'brand',
                    OfferEventKind::RateRemoved, OfferEventKind::PromotionStopped => 'muted',
                    OfferEventKind::CodeLocked, OfferEventKind::Published, OfferEventKind::Restored => 'success',
                    OfferEventKind::Created, OfferEventKind::Archived, OfferEventKind::ScheduleCancelled => 'muted',
                    default => 'ink',
                },
            ];
        }

        // Une offre d'avant l'historique : sa création se lit dans sa date.
        if (! $events->contains(fn (OfferEvent $e): bool => $e->kind === OfferEventKind::Created)) {
            $items[] = ['date' => $date(CarbonImmutable::parse($offer->created_at)), 'text' => $h('created'), 'who' => '', 'tone' => 'muted'];
        }

        return $items;
    }

    /**
     * « Promo de Noël créée : −20 % sur 3 mois, 6 mois, du 15 déc. au 31 déc. »
     *
     * @param  array<string, mixed>  $data
     */
    private function promotionText(Offer $offer, OfferEventKind $kind, array $data, string $locale): string
    {
        $h = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.history.'.$key, $replace, $locale);
        $name = (string) ($data['name'] ?? '');
        if ($kind === OfferEventKind::PromotionStopped) {
            return $h('promotion_stopped', ['name' => $name]);
        }
        $codes = is_array($data['codes'] ?? null) ? $data['codes'] : [];
        if ($codes === []) {
            return $h('promotion_left', ['name' => $name]);
        }
        $durations = OfferDuration::withTrashed()->where('offer_id', $offer->id)->get()->keyBy('code');
        $labels = [];
        foreach ($codes as $code) {
            $duration = $durations->get((string) $code);
            $labels[] = $duration instanceof OfferDuration ? PriceRow::label($offer, $duration, $locale) : (string) $code;
        }
        $currency = is_string($data['currency'] ?? null) ? $data['currency'] : null;
        $amount = is_int($data['amount'] ?? null) && $currency !== null ? Money::of($data['amount'], $currency) : null;

        return $h($kind === OfferEventKind::PromotionAdded ? 'promotion_added' : 'promotion_changed', [
            'name' => $name,
            'discount' => PromotionTerms::discount(PromotionDiscount::tryFrom((string) ($data['kind'] ?? '')) ?? PromotionDiscount::Percent, is_int($data['percent'] ?? null) ? $data['percent'] : null, $amount, $locale),
            'list' => implode(', ', $labels),
            'period' => PromotionTerms::period((string) ($data['from'] ?? ''), (string) ($data['to'] ?? ''), $locale),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $names
     */
    private function updateText(OfferKind $kind, array $data, array $names, string $locale): string
    {
        $h = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.history.'.$key, $replace, $locale);
        $parts = [];
        if (is_array($data['name'] ?? null) && count($data['name']) === 2) {
            $parts[] = $h('renamed', ['from' => (string) $data['name'][0], 'to' => (string) $data['name'][1]]);
        }
        foreach (['added', 'removed'] as $key) {
            if (is_array($data[$key] ?? null)) {
                $labels = array_map(fn (mixed $d): string => is_array($d) ? $this->durationText($kind, $d, $locale) : '', $data[$key]);
                $parts[] = $h($key, ['list' => implode(', ', array_filter($labels))]);
            }
        }
        if (! empty($data['rules'])) {
            $parts[] = $h('rules');
        }
        $lines = $this->lineData(['lines' => $data['prices'] ?? []]);
        if ($lines !== []) {
            $parts[] = $h('prices', ['list' => $this->lines($kind, $lines, $names, $locale)]);
        }

        return $parts !== [] ? implode(' · ', $parts) : $h('updated');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{code: string, value: int|null, unit: string|null, sessions: int|null, branch: int, old: int|null, new: int|null, currency: string}>
     */
    private function lineData(array $data): array
    {
        $lines = [];
        foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
            if (is_array($line)) {
                $lines[] = [
                    'code' => (string) ($line['code'] ?? ''),
                    'value' => isset($line['value']) ? (int) $line['value'] : null,
                    'unit' => isset($line['unit']) ? (string) $line['unit'] : null,
                    'sessions' => isset($line['sessions']) ? (int) $line['sessions'] : null,
                    'branch' => (int) ($line['branch'] ?? 0),
                    'old' => isset($line['old']) ? (int) $line['old'] : null,
                    'new' => isset($line['new']) ? (int) $line['new'] : null,
                    'currency' => (string) ($line['currency'] ?? ''),
                ];
            }
        }

        return $lines;
    }

    /**
     * « 1 mois 15 000 F → 17 000 F (Calavi, Fidjrossè) ; 3 mois … » : une même ligne pour les
     * succursales qui changent de la même façon.
     *
     * @param  list<array{code: string, value: int|null, unit: string|null, sessions: int|null, branch: int, old: int|null, new: int|null, currency: string}>  $lines
     * @param  array<int, string>  $names
     */
    private function lines(OfferKind $kind, array $lines, array $names, string $locale, bool $withBranches = true): string
    {
        $h = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.history.'.$key, $replace, $locale);
        $grouped = [];
        foreach ($lines as $line) {
            $key = $line['code'].'|'.$line['old'].'|'.$line['new'];
            $grouped[$key] ??= ['line' => $line, 'branches' => []];
            $grouped[$key]['branches'][] = $names[$line['branch']] ?? '#'.$line['branch'];
        }
        $several = count(array_unique(array_column($lines, 'branch'))) > 1 || count($names) > 1;

        $texts = [];
        foreach ($grouped as $group) {
            $line = $group['line'];
            $label = $this->durationText($kind, $line, $locale);
            $money = fn (?int $minor): string => $minor !== null && $line['currency'] !== '' ? Money::of($minor, $line['currency'])->format($locale) : '';
            $text = match (true) {
                $line['old'] === null => $h('line_new', ['label' => $label, 'new' => $money($line['new'])]),
                $line['new'] === null => $h('line_removed', ['label' => $label]),
                default => $h('line', ['label' => $label, 'old' => $money($line['old']), 'new' => $money($line['new'])]),
            };
            $texts[] = $withBranches && $several ? $h('in_branches', ['line' => $text, 'branches' => implode(', ', $group['branches'])]) : $text;
        }

        return implode(' ; ', $texts);
    }

    /**
     * @param  array<array-key, mixed>  $d
     */
    private function durationText(OfferKind $kind, array $d, string $locale): string
    {
        $unit = isset($d['unit']) && is_string($d['unit']) ? DurationUnit::tryFrom($d['unit']) : null;
        $label = OfferTerms::durationLabel($kind, isset($d['value']) ? (int) $d['value'] : null, $unit, isset($d['sessions']) ? (int) $d['sessions'] : null, $locale);

        return $label !== '' ? $label : Translate::text('catalog::catalog.list.single_row', [], $locale);
    }

    private function length(int $value, DurationUnit $unit, string $locale): string
    {
        return OfferTerms::durationLabel(OfferKind::Membership, $value, $unit, null, $locale);
    }
}
