<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Support\Money\Money;

/**
 * Les offres du site par offre (pas par durée) : une carte « Illimité, dès 10 800 F par mois » qui
 * mène à la page de l'offre, où l'on choisit la durée. Le prix de chaque durée se compare au
 * prix au mois de la plus courte, tel qu'on le paierait aujourd'hui (« −28 % ») : si une
 * promotion rend le mois moins cher, les longues durées n'affichent pas de fausse économie.
 *
 * @phpstan-type OfferCard array{offer: string, name: string, description: string, kind: OfferKind, allBranches: bool, from: Money, perMonth: bool, multi: bool, durations: list<string>, promo: PriceQuote|null, next: string|null, quotes: non-empty-list<PriceQuote>}
 */
final readonly class OfferCards
{
    /**
     * @param  list<PriceQuote>  $quotes  les durées en vente sur le site, au prix en ligne, dans l'ordre d'affichage
     * @return list<OfferCard>
     */
    public function cards(array $quotes): array
    {
        /** @var array<string, non-empty-list<PriceQuote>> $groups */
        $groups = [];
        foreach ($quotes as $quote) {
            $groups[$this->offerId($quote)][] = $quote;
        }

        $cards = [];
        foreach ($groups as $offerId => $group) {
            $first = $group[0]->offer;
            // « Dès » : le plus bas prix au mois d'un abonnement, sinon le plus bas prix.
            $perMonth = $first->kind === OfferKind::Membership && $this->months($group[0]) > 0;
            $from = null;
            $fromQuote = $group[0];
            $promo = null;
            $next = null;
            foreach ($group as $quote) {
                if ($quote->offer->nextPrice !== null && $quote->offer->nextFrom !== null && ($next === null || $quote->offer->nextFrom < $next)) {
                    $next = $quote->offer->nextFrom;
                }
                $value = $perMonth && $this->months($quote) > 0 ? $this->monthly($quote) : $quote->price;
                if ($from === null || $value->lessThan($from)) {
                    $from = $value;
                    $fromQuote = $quote;
                }
                if ($quote->isPromotion() && ($promo === null || $quote->saving()->greaterThan($promo->saving()))) {
                    $promo = $quote;
                }
            }
            $cards[] = [
                'offer' => $offerId,
                'name' => $first->offerName !== '' ? $first->offerName : $first->name,
                'description' => $first->description,
                'kind' => $first->kind,
                'allBranches' => $first->allBranchesAccess,
                'from' => $from,
                'perMonth' => $perMonth,
                'multi' => count($group) > 1,
                'durations' => array_values(array_filter(array_map(fn (PriceQuote $q): string => $q->offer->durationLabel, $group))),
                // La promotion du prix « dès » d'abord, pour que la pastille et le prix disent la même chose.
                'promo' => $fromQuote->isPromotion() ? $fromQuote : $promo,
                // Le premier jour où un prix de l'offre change : la carte l'annonce, la page le détaille.
                'next' => $next,
                'quotes' => $group,
            ];
        }

        return $cards;
    }

    /**
     * L'offre (désignée par elle-même ou par l'une de ses durées), si elle est en vente sur le site ici.
     *
     * @param  list<PriceQuote>  $quotes
     * @return OfferCard|null
     */
    public function card(array $quotes, string $offerOrDuration): ?array
    {
        foreach ($this->cards($quotes) as $card) {
            if ($card['offer'] === $offerOrDuration) {
                return $card;
            }
            foreach ($card['quotes'] as $quote) {
                if ($quote->offer->publicId === $offerOrDuration) {
                    return $card;
                }
            }
        }

        return null;
    }

    /**
     * Ce que la durée fait gagner par rapport à la plus courte de l'offre prise mois après mois
     * (« −28 % ») ; null si l'offre ne se compte pas en mois ou s'il n'y a rien à gagner.
     *
     * @param  list<PriceQuote>  $group
     */
    public function discount(array $group, PriceQuote $quote): ?int
    {
        $base = $this->base($group);
        $months = $this->months($quote);
        if ($base === null || $months <= $this->months($base) || $base->price->amountMinor <= 0) {
            return null;
        }
        $reference = intdiv($base->price->amountMinor * $months, max(1, $this->months($base)));
        if ($reference <= 0) {
            return null;
        }
        $percent = (int) floor(100 - ($quote->price->amountMinor * 100 / $reference));

        return $percent >= 1 ? $percent : null;
    }

    /**
     * Ce que le client gagne : par rapport au prix public, ou, pour un abonnement de plusieurs mois,
     * par rapport à la durée la plus courte prise mois après mois.
     *
     * @param  list<PriceQuote>  $group
     */
    public function saving(array $group, PriceQuote $quote): Money
    {
        $base = $this->base($group);
        $months = $this->months($quote);
        if ($base !== null && $months > $this->months($base)) {
            $reference = intdiv($base->price->amountMinor * $months, max(1, $this->months($base)));
            $saving = $reference - $quote->price->amountMinor;
            if ($saving > $quote->saving()->amountMinor) {
                return Money::of($saving, $quote->price->currency->code);
            }
        }

        return $quote->saving();
    }

    /** Le prix au mois d'un abonnement (« 10 800 F par mois »). */
    public function monthly(PriceQuote $quote): Money
    {
        $months = $this->months($quote);

        return $months > 1 ? $quote->price->allocate(array_fill(0, $months, 1))[0] : $quote->price;
    }

    public function months(PriceQuote $quote): int
    {
        $offer = $quote->offer;
        if ($offer->kind !== OfferKind::Membership || $offer->durationValue === null) {
            return 0;
        }

        return match ($offer->durationUnit) {
            DurationUnit::Month => $offer->durationValue,
            DurationUnit::Year => 12 * $offer->durationValue,
            default => 0,
        };
    }

    /**
     * La durée la plus courte comptée en mois : la référence des économies.
     *
     * @param  list<PriceQuote>  $group
     */
    private function base(array $group): ?PriceQuote
    {
        $base = null;
        foreach ($group as $quote) {
            $months = $this->months($quote);
            if ($months > 0 && ($base === null || $months < $this->months($base))) {
                $base = $quote;
            }
        }

        return $base;
    }

    private function offerId(PriceQuote $quote): string
    {
        return $quote->offer->offerPublicId !== '' ? $quote->offer->offerPublicId : $quote->offer->publicId;
    }
}
