<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPromotion;

/**
 * Ce que l'historique d'une offre garde d'une durée et de ses règles.
 */
final class OfferHistoryData
{
    /**
     * @return array{code: string, value: int|null, unit: string|null, sessions: int|null}
     */
    public static function duration(OfferDuration $duration): array
    {
        return [
            'code' => $duration->code,
            'value' => $duration->duration_value,
            'unit' => $duration->duration_unit?->value,
            'sessions' => $duration->sessions,
        ];
    }

    /**
     * Les règles comparées avant et après une modification.
     *
     * @return array{access: string, pause: string, site: string, reserved: string, description: string, highlights: string}
     */
    public static function rules(Offer $offer): array
    {
        return [
            'access' => $offer->all_branches_access ? 'all' : 'branch',
            'pause' => $offer->allow_pause ? 'yes' : 'no',
            'site' => $offer->is_public ? 'yes' : 'no',
            'reserved' => (string) ($offer->convention_id ?? ''),
            'description' => $offer->description->in((string) config('app.locale')),
            'highlights' => implode(' | ', $offer->highlights->in((string) config('app.locale'))),
        ];
    }

    /**
     * Une promotion vue depuis une offre : ses codes de durée visés (vide = l'offre en est retirée).
     *
     * @param  list<string>  $codes
     * @return array{promotion: string, name: string, kind: string, percent: int|null, amount: int|null, currency: string|null, from: string, to: string, codes: list<string>}
     */
    public static function promotion(OfferPromotion $promotion, array $codes): array
    {
        return [
            'promotion' => $promotion->public_id,
            'name' => $promotion->name->in((string) config('app.locale')),
            'kind' => $promotion->discount_kind->value,
            'percent' => $promotion->percent,
            'amount' => $promotion->amount_minor,
            'currency' => $promotion->currency,
            'from' => $promotion->starts_on->toDateString(),
            'to' => $promotion->ends_on->toDateString(),
            'codes' => $codes,
        ];
    }
}
