<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Support\Offers\HolderStanding;
use Carbon\CarbonImmutable;

/**
 * Les offres de la caisse, en tuiles : une par offre, avec le plus bas prix de ce client, ce qui
 * le baisse (tarif réservé, promotion) et ce qui la ferme (découverte déjà prise). Les durées de
 * l'offre choisie disent chacune leur prix et pourquoi.
 */
final readonly class DeskCatalog
{
    /**
     * @param  list<PriceQuote>  $quotes  ce que ce client peut acheter ici, au meilleur prix
     * @param  HolderStanding|null  $standing  null = pas encore de client choisi
     * @return list<array{offer: string, name: string, kind: string, icon: string, from: string, multi: bool, off: bool, badge: array{text: string, tone: string}|null, next: string|null, durations: list<array{publicId: string, code: string, label: string, price: string, was: string|null, why: string, reduced: bool, next: string|null}>}>
     */
    public function tiles(array $quotes, ?HolderStanding $standing, string $search, string $locale): array
    {
        /** @var array<string, list<PriceQuote>> $groups */
        $groups = [];
        foreach ($quotes as $quote) {
            $groups[$quote->offer->offerPublicId !== '' ? $quote->offer->offerPublicId : $quote->offer->publicId][] = $quote;
        }

        $term = mb_strtolower(trim($search));
        $tiles = [];
        foreach ($groups as $offerId => $group) {
            $first = $group[0]->offer;
            $name = $first->offerName !== '' ? $first->offerName : $first->name;
            if ($term !== '' && ! $this->matches($group, $name, $term)) {
                continue;
            }
            $lowest = $group[0]->price;
            foreach ($group as $quote) {
                if ($quote->price->lessThan($lowest)) {
                    $lowest = $quote->price;
                }
            }
            [$off, $badge] = $this->badge($group, $standing, $locale);
            $tiles[] = [
                'offer' => $offerId,
                'name' => $name,
                'kind' => $first->kind->value,
                'icon' => match ($first->kind) {
                    OfferKind::Membership => 'repeat',
                    OfferKind::Pass => 'ticket',
                    OfferKind::Single => 'dumbbell',
                    OfferKind::Trial => 'sparkles',
                },
                'from' => $lowest->format($locale),
                'multi' => count($group) > 1,
                'off' => $off,
                'badge' => $badge,
                'next' => $this->next($group, count($group) > 1, $locale),
                'durations' => array_map(fn (PriceQuote $q): array => [
                    'publicId' => $q->offer->publicId,
                    'code' => $q->offer->code,
                    'label' => $q->offer->durationLabel !== '' ? $q->offer->durationLabel : $name,
                    'price' => $q->price->format($locale),
                    'was' => $q->isReduced() ? $q->offer->price->format($locale) : null,
                    'why' => $this->why($q, $locale),
                    'reduced' => $q->isReduced(),
                    'next' => $this->next([$q], false, $locale),
                ], $group),
            ];
        }

        return $tiles;
    }

    /**
     * Le premier jour d'une formule prise « à la suite » de l'abonnement en cours, ou null s'il n'y
     * a rien à enchaîner (pas d'abonnement, ou il finit avant aujourd'hui).
     */
    public function nextStart(?HolderStanding $standing, string $today): ?string
    {
        if ($standing?->coveredUntil === null || $standing->coveredUntil < $today) {
            return null;
        }

        return CarbonImmutable::parse($standing->coveredUntil)->addDay()->toDateString();
    }

    /**
     * @param  list<PriceQuote>  $group
     */
    private function matches(array $group, string $name, string $term): bool
    {
        if (str_contains(mb_strtolower($name), $term)) {
            return true;
        }
        foreach ($group as $quote) {
            if (str_contains(mb_strtolower($quote->offer->code), $term)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<PriceQuote>  $group
     * @return array{0: bool, 1: array{text: string, tone: string}|null}
     */
    private function badge(array $group, ?HolderStanding $standing, string $locale): array
    {
        $offer = $group[0]->offer;
        if ($offer->kind === OfferKind::Trial) {
            if ($standing?->trialOn !== null) {
                return [true, ['text' => __('sales::sales.desk.trial_taken', ['date' => $this->day($standing->trialOn, $locale)], $locale), 'tone' => 'muted']];
            }
            if ($standing !== null && ! $standing->isNew) {
                return [true, ['text' => __('sales::sales.desk.trial_new_only', [], $locale), 'tone' => 'muted']];
            }

            return [false, ['text' => __('sales::sales.desk.trial_once', [], $locale), 'tone' => 'success']];
        }
        if ($offer->conventionId !== null) {
            return [false, ['text' => __('sales::sales.desk.reserved_offer', [], $locale), 'tone' => 'brand']];
        }
        foreach ($group as $quote) {
            if (str_starts_with($quote->rule, 'rate:')) {
                return [false, ['text' => __('sales::sales.desk.badge_rate', [], $locale), 'tone' => 'brand']];
            }
        }
        foreach ($group as $quote) {
            if ($quote->isPromotion()) {
                return [false, ['text' => $quote->label, 'tone' => 'brand']];
            }
        }

        return [false, null];
    }

    /** « Promo de Noël −20 % », « 13 500 F / mois », « valable 2 mois ». */
    private function why(PriceQuote $quote, string $locale): string
    {
        if ($quote->isReduced()) {
            return $quote->label;
        }
        $offer = $quote->offer;
        $months = match ($offer->durationUnit) {
            DurationUnit::Month => (int) $offer->durationValue,
            DurationUnit::Year => 12 * (int) $offer->durationValue,
            default => 0,
        };
        if ($offer->kind === OfferKind::Membership && $months > 1) {
            return __('sales::sales.desk.per_month', ['price' => $quote->price->allocate(array_fill(0, $months, 1))[0]->format($locale)], $locale);
        }
        if ($offer->kind === OfferKind::Pass && $offer->durationValue !== null && $offer->durationUnit !== null) {
            return __('sales::sales.desk.valid_for', [
                'duration' => trans_choice('sales::sales.units.'.$offer->durationUnit->value, $offer->durationValue, ['count' => $offer->durationValue], $locale),
            ], $locale);
        }

        return '';
    }

    /**
     * Un nouveau prix programmé, à annoncer avant qu'il ne s'applique (« 18 000 F dès le 1 janv. »).
     *
     * @param  list<PriceQuote>  $group
     */
    private function next(array $group, bool $withLabel, string $locale): ?string
    {
        foreach ($group as $quote) {
            $offer = $quote->offer;
            if ($offer->nextPrice !== null && $offer->nextFrom !== null) {
                $text = __('sales::sales.desk.next_price', ['price' => $offer->nextPrice->format($locale), 'date' => OfferTerms::day($offer->nextFrom, $locale)], $locale);

                return $withLabel && $offer->durationLabel !== '' ? $offer->durationLabel.' : '.$text : $text;
            }
        }

        return null;
    }

    private function day(string $day, string $locale): string
    {
        return CarbonImmutable::parse($day)->settings(['locale' => $locale])->isoFormat('D MMM YYYY');
    }
}
