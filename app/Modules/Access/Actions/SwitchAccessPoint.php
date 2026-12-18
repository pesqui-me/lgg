<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AccessPoint;
use Carbon\CarbonImmutable;

/** Coupe ou rallume un point d'accès : coupé, la borne affiche « Passez à l'accueil ». */
final readonly class SwitchAccessPoint
{
    public function handle(AccessPoint $point, bool $on): AccessPoint
    {
        $point->forceFill(['disabled_at' => $on ? null : CarbonImmutable::now()])->save();

        return $point;
    }
}
