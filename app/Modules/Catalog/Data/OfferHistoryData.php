<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;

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
     * @return array{access: string, pause: string, site: string, reserved: string, description: string}
     */
    public static function rules(Offer $offer): array
    {
        return [
            'access' => $offer->all_branches_access ? 'all' : 'branch',
            'pause' => $offer->allow_pause ? 'yes' : 'no',
            'site' => $offer->is_public ? 'yes' : 'no',
            'reserved' => (string) ($offer->convention_id ?? ''),
            'description' => $offer->description->in((string) config('app.locale')),
        ];
    }
}
