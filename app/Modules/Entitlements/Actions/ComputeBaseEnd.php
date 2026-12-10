<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use Carbon\CarbonImmutable;

/**
 * Dernier jour d'un droit sans pause : 1 mois à partir du 10 décembre finit le 9 janvier.
 * Une séance sans durée vaut pour son jour ; un carnet sans durée n'a pas de date de fin.
 */
final readonly class ComputeBaseEnd
{
    public function handle(CarbonImmutable $startsOn, OfferKind $kind, ?int $value, ?DurationUnit $unit): ?CarbonImmutable
    {
        if ($value === null || $unit === null) {
            return $kind === OfferKind::Single ? $startsOn : null;
        }

        $end = match ($unit) {
            DurationUnit::Day => $startsOn->addDays($value),
            DurationUnit::Week => $startsOn->addWeeks($value),
            DurationUnit::Month => $startsOn->addMonthsNoOverflow($value),
            DurationUnit::Year => $startsOn->addYearsNoOverflow($value),
        };

        return $end->subDay();
    }
}
