<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presenters;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Support\I18n\Translate;

/**
 * Conditions d'une offre en une phrase : « Accès illimité, 3 mois », « 10 séances sur 2 mois ».
 */
final class OfferTerms
{
    public static function describe(OfferKind $kind, ?int $durationValue, ?DurationUnit $unit, ?int $sessions): string
    {
        $duration = $durationValue !== null && $unit !== null
            ? trans_choice('catalog::catalog.units.'.$unit->value, $durationValue, ['count' => $durationValue])
            : '';

        return Translate::text('catalog::catalog.terms.'.$kind->value, [
            'duration' => $duration,
            'sessions' => $sessions ?? 0,
        ]);
    }

    public static function kind(OfferKind $kind): string
    {
        return Translate::text('catalog::catalog.kinds.'.$kind->value);
    }
}
