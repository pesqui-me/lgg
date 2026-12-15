<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Support\Money\Money;

/**
 * Ce que montre l'affiche A4 d'une offre dans un club : nom, accroche, points forts, durées et
 * prix « dès » au prix affiché (une promotion passe, l'affiche reste au mur). Rien si l'offre ne
 * se vend pas en ligne dans ce club.
 *
 * @phpstan-type Poster array{name: string, kind: string, pitch: string, highlights: list<string>, durations: list<string>, from: Money, perMonth: bool}
 */
final readonly class OfferPoster
{
    public function __construct(private OfferDirectory $directory) {}

    /**
     * @return Poster|null
     */
    public function for(string $offerPublicId, int $branchId, ?string $locale = null): ?array
    {
        $locale ??= app()->getLocale();
        $durations = array_values(array_filter(
            $this->directory->publicForBranch($branchId, $locale),
            fn (OfferSummary $summary): bool => $summary->offerPublicId === $offerPublicId,
        ));
        $offer = Offer::query()->where('public_id', $offerPublicId)->first();
        if ($durations === [] || $offer === null) {
            return null;
        }

        $first = $durations[0];
        $perMonth = $first->kind === OfferKind::Membership && $this->months($first) > 0;
        $from = null;
        foreach ($durations as $duration) {
            $months = $this->months($duration);
            // Le même calcul que la carte du site : le prix au mois arrondi au-dessus.
            $value = $perMonth && $months > 1 ? $duration->price->allocate(array_fill(0, $months, 1))[0] : $duration->price;
            if ($from === null || $value->lessThan($from)) {
                $from = $value;
            }
        }

        return [
            'name' => $first->offerName !== '' ? $first->offerName : $first->name,
            'kind' => OfferTerms::kind($first->kind, $locale),
            'pitch' => $offer->description->in($locale),
            'highlights' => $offer->highlights->in($locale),
            'durations' => array_values(array_filter(array_map(fn (OfferSummary $d): string => $d->durationLabel, $durations))),
            'from' => $from,
            'perMonth' => $perMonth,
        ];
    }

    private function months(OfferSummary $summary): int
    {
        return $summary->kind === OfferKind::Membership ? (OfferTerms::months($summary->durationValue, $summary->durationUnit) ?? 0) : 0;
    }
}
