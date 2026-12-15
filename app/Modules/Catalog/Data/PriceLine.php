<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Modules\Catalog\Models\OfferDuration;

/**
 * Une ligne de changement de prix, figée dans l'historique : la durée (pour la nommer dans la
 * langue de celui qui lit), la succursale et les montants en unités mineures.
 *
 * @phpstan-type PriceLineData array{code: string, value: int|null, unit: string|null, sessions: int|null, branch: int, old: int|null, new: int|null, currency: string}
 */
final class PriceLine
{
    /**
     * @return PriceLineData
     */
    public static function of(OfferDuration $duration, int $branchId, ?int $old, ?int $new, string $currency): array
    {
        return [
            'code' => $duration->code,
            'value' => $duration->duration_value,
            'unit' => $duration->duration_unit?->value,
            'sessions' => $duration->sessions,
            'branch' => $branchId,
            'old' => $old,
            'new' => $new,
            'currency' => $currency,
        ];
    }
}
