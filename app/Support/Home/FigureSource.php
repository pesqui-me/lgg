<?php

declare(strict_types=1);

namespace App\Support\Home;

use Carbon\CarbonImmutable;

/**
 * Un module qui donne des chiffres aux accueils et au point du jour.
 */
interface FigureSource
{
    /**
     * Chiffres de la succursale entre $from (inclus) et $to (exclu), instants en UTC.
     *
     * $flowsOnly : seulement les chiffres comparables (flux), pour calculer le jour habituel sans
     * recompter les états (abonnés…), qui ne se comparent pas.
     *
     * @return list<Figure>
     */
    public function figures(int $branchId, CarbonImmutable $from, CarbonImmutable $to, bool $flowsOnly = false): array;
}
