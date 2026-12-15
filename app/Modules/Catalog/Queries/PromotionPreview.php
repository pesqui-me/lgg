<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Presenters\PriceRow;
use App\Modules\Catalog\Presenters\PromotionTerms;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Ce que l'écran d'une promotion montre pendant la saisie : les prix à choisir, ce que le client
 * verra (prix barrés), l'exemple « jamais de cumul » avec un tarif réservé, l'alerte du moment et
 * le résumé. Rien n'est enregistré ici.
 */
final readonly class PromotionPreview
{
    public function __construct(
        private BranchToday $today,
        private Branches $branches,
        private Settings $settings,
        private BestPrice $best,
    ) {}

    /**
     * @param  array{name: string, durations: list<string>, discount: string, value: string, from: string, to: string, who: string, branches: list<int>, atDesk: bool, onSite: bool, codeOn: bool, code: string, limitOn: bool, limit: string, existing: bool, waivesFee?: bool}  $state
     * @return array<string, mixed>
     */
    public function handle(array $state, string $locale): array
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.promotions.'.$key, $replace, $locale);
        $names = $this->branches->names($this->branches->activeIds());
        $previewBranch = $state['branches'][0] ?? (array_key_first($names) ?? 0);
        $day = $this->today->day($previewBranch ?: null);
        $today = $this->today->day();

        $offers = Offer::query()
            ->where('kind', '!=', OfferKind::Trial->value)
            ->with(['durations', 'rates.prices', 'prices' => fn ($q) => $q->withoutGlobalScope('branch')->where('branch_id', $previewBranch)])
            ->orderBy('sort_order')->orderBy('code')
            ->get();

        $chosen = array_flip($state['durations']);
        $groups = [];
        /** @var list<array{offer: Offer, duration: OfferDuration, price: Money|null}> $picked */
        $picked = [];
        foreach ($offers as $offer) {
            $items = [];
            foreach ($offer->durations as $duration) {
                $row = $offer->prices->firstWhere('offer_duration_id', $duration->id);
                $price = $row !== null && $row->is_available ? $row->priceOn($day) : null;
                $on = isset($chosen[$duration->public_id]);
                $items[] = ['publicId' => $duration->public_id, 'label' => PriceRow::label($offer, $duration, $locale), 'on' => $on, 'price' => $price?->format($locale)];
                if ($on) {
                    $picked[] = ['offer' => $offer, 'duration' => $duration, 'price' => $price];
                }
            }
            if ($items !== []) {
                $groups[] = [
                    'publicId' => $offer->public_id,
                    'name' => $offer->name->in($locale),
                    'icon' => $offer->kind->icon(),
                    'draft' => $offer->status->value === 'draft',
                    'all' => count(array_filter($items, fn (array $i): bool => $i['on'])) === count($items),
                    'items' => $items,
                ];
            }
        }

        $draft = $this->draft($state);
        $value = $this->number($state['value']);
        $preview = [];
        $lowest = null;
        foreach ($picked as $p) {
            if ($p['price'] === null) {
                continue;
            }
            $lowest = $lowest === null || $p['price']->lessThan($lowest) ? $p['price'] : $lowest;
            $now = $draft?->apply($p['price']);
            $months = OfferTerms::months($p['duration']->duration_value, $p['duration']->duration_unit);
            $preview[] = [
                'label' => OfferTerms::fullName($p['offer']->name->in($locale), $p['offer']->kind, PriceRow::label($p['offer'], $p['duration'], $locale)),
                'sub' => $now !== null && $months !== null && $months > 1 ? $t('per_month', ['amount' => OfferTerms::perMonth($now, $months)->format($locale)]) : '',
                'was' => $now !== null ? $p['price']->format($locale) : '',
                'now' => ($now ?? $p['price'])->format($locale),
            ];
        }

        $warning = $this->warning($state, $value, $picked, $lowest, $today, $locale);
        $discountText = $draft !== null ? PromotionTerms::discountOf($draft, $locale) : '';
        $to = $this->validDay($state['to']);
        $from = $this->validDay($state['from']);
        $channels = array_filter([$state['atDesk'] ? $t('sum_desk') : null, $state['onSite'] ? $t('sum_site') : null]);
        $where = array_values(array_intersect_key($names, array_flip($state['branches'])));

        return [
            'groups' => $groups,
            'branchNames' => $names,
            'previewBranch' => $names[$previewBranch] ?? '',
            'preview' => $preview,
            'badge' => $discountText !== '' && $to !== null ? $discountText.' · '.PromotionTerms::until($to, $locale) : $discountText,
            'warning' => $warning,
            'stack' => $this->stack($picked, $draft, $state, $locale),
            'summary' => implode(' · ', array_filter([
                $from !== null && $to !== null ? PromotionTerms::period($from, $to, $locale) : null,
                trans_choice('catalog::catalog.promotions.sum_prices', count($picked), ['count' => count($picked)], $locale),
                $state['who'] === PromotionAudience::NewClients->value ? $t('sum_new') : $t('sum_all'),
                $channels !== [] ? implode($t('and'), $channels) : $t('sum_nowhere'),
                $where !== [] ? implode($t('and'), $where) : $t('sum_no_branch'),
                $state['codeOn'] && trim($state['code']) !== '' ? $t('sum_code', ['code' => mb_strtoupper(trim($state['code']))]) : null,
                $state['limitOn'] && (int) $state['limit'] > 0 ? trans_choice('catalog::catalog.promotions.sum_limit', (int) $state['limit'], ['count' => (int) $state['limit']], $locale) : null,
                ($state['waivesFee'] ?? false) ? $t('sum_fee') : null,
            ])),
            'launch' => match (true) {
                $state['existing'] => $t('save'),
                $from !== null && $from > $today => $t('schedule', ['day' => OfferTerms::day($from, $locale)]),
                default => $t('launch'),
            },
            'later' => $from !== null && $from > $today,
            // « F CFA », comme sur les prix : le symbole que la caisse affiche, pas le code ISO.
            'currency' => trim((string) preg_replace('/[\d\s\x{00a0}\x{202f},.]+/u', ' ', Money::of(0, (string) $this->settings->get('organization.currency'))->format($locale))),
        ];
    }

    /**
     * Une promotion non enregistrée, pour calculer les prix pendant la saisie.
     *
     * @param  array{discount: string, value: string}  $state
     */
    private function draft(array $state): ?OfferPromotion
    {
        $value = $this->number($state['value']);
        if ($state['discount'] === PromotionDiscount::Percent->value) {
            $percent = (int) $value;

            return $value !== null && $percent >= 1 && $percent <= 99
                ? new OfferPromotion(['discount_kind' => PromotionDiscount::Percent, 'percent' => $percent])
                : null;
        }
        $currency = (string) $this->settings->get('organization.currency');
        try {
            $amount = Money::fromDecimal((string) $value, $currency);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $amount->isPositive()
            ? new OfferPromotion(['discount_kind' => PromotionDiscount::Amount, 'amount_minor' => $amount->amountMinor, 'currency' => $currency])
            : null;
    }

    private function number(string $value): ?string
    {
        $value = str_replace([' ', "\u{00A0}", "\u{202F}", '%'], '', trim($value));

        return preg_match('/^\d+([.,]\d+)?$/', $value) === 1 ? $value : null;
    }

    private function validDay(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : null;
    }

    /**
     * L'alerte du moment : bloquante (rouge) ou à vérifier (orange). Les mêmes règles que
     * l'enregistrement, pour que rien ne surprenne au clic.
     *
     * @param  array{discount: string, from: string, to: string, existing: bool}  $state
     * @param  list<array{offer: Offer, duration: OfferDuration, price: Money|null}>  $picked
     * @return array{text: string, bad: bool}|null
     */
    private function warning(array $state, ?string $value, array $picked, ?Money $lowest, string $today, string $locale): ?array
    {
        $e = fn (string $key, array $replace = []): array => ['text' => Translate::text('catalog::catalog.errors.'.$key, $replace, $locale), 'bad' => true];
        $percent = $state['discount'] === PromotionDiscount::Percent->value;
        $from = $this->validDay($state['from']);
        $to = $this->validDay($state['to']);

        return match (true) {
            $picked === [] => $e('promo_prices_required'),
            $value === null || (float) str_replace(',', '.', $value) <= 0 => $e($percent ? 'promo_percent' : 'promo_amount'),
            $percent && (int) $value >= 100 => $e('promo_free'),
            ! $percent && $lowest !== null && $this->draft(['discount' => $state['discount'], 'value' => $value])?->apply($lowest) === null => $e('promo_amount_too_high', ['price' => $lowest->format($locale)]),
            $from === null || $to === null => $e('promo_dates'),
            $to < $from => $e('promo_dates_order'),
            ! $state['existing'] && $to < $today => $e('promo_ended'),
            $percent && (int) $value > 40 => ['text' => Translate::text('catalog::catalog.promotions.strong', [], $locale), 'bad' => false],
            default => null,
        };
    }

    /**
     * « Jamais de cumul » sur un exemple réel : le premier prix choisi qui a un tarif réservé.
     *
     * @param  list<array{offer: Offer, duration: OfferDuration, price: Money|null}>  $picked
     * @param  array{name: string, who: string}  $state
     * @return array{intro: string, rows: list<array{k: string, v: string, win: bool}>, out: string}|null
     */
    private function stack(array $picked, ?OfferPromotion $draft, array $state, string $locale): ?array
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.promotions.'.$key, $replace, $locale);
        foreach ($picked as $p) {
            if ($p['price'] === null) {
                continue;
            }
            /** @var Collection<int, OfferRate> $rates */
            $rates = $p['offer']->rates;
            foreach ($rates as $rate) {
                $row = $rate->prices->firstWhere('offer_duration_id', $p['duration']->id);
                if ($row === null || $row->currency !== $p['price']->currency->code) {
                    continue;
                }
                // Le premier tarif trouvé sert d'exemple : on s'arrête là.
                $rateName = $this->best->name($rate, $this->best->conventionNames(), $locale);
                $public = $p['price'];
                $promo = $state['who'] === PromotionAudience::All->value ? $draft?->apply($public) : null;
                $ratePrice = $row->price;
                // Le même ordre qu'à la caisse : prix public, puis tarif réservé, puis promotion.
                $best = $public;
                $winner = 'public';
                if ($ratePrice->lessThan($best)) {
                    $best = $ratePrice;
                    $winner = 'rate';
                }
                if ($promo !== null && $promo->lessThan($best)) {
                    $best = $promo;
                    $winner = 'promo';
                }
                $name = trim($state['name']) !== '' ? trim($state['name']) : $t('this_promo');

                return [
                    'intro' => $t('stack_intro', ['name' => $rateName, 'offer' => OfferTerms::fullName($p['offer']->name->in($locale), $p['offer']->kind, PriceRow::label($p['offer'], $p['duration'], $locale))]),
                    'rows' => [
                        ['k' => $t('stack_public'), 'v' => $public->format($locale), 'win' => $winner === 'public'],
                        ['k' => $state['who'] === PromotionAudience::All->value ? $name : $t('stack_new_only', ['name' => $name]), 'v' => $promo?->format($locale) ?? '—', 'win' => $winner === 'promo'],
                        ['k' => $t('stack_rate', ['name' => $rateName]), 'v' => $ratePrice->format($locale), 'win' => $winner === 'rate'],
                    ],
                    'out' => $t('stack_out_'.$winner, ['price' => $best->format($locale)]),
                ];
            }
        }

        return null;
    }
}
