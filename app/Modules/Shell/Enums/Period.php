<?php

declare(strict_types=1);

namespace App\Modules\Shell\Enums;

use Carbon\CarbonImmutable;

/**
 * Période des chiffres d'accueil, toujours « jusqu'à maintenant » dans le fuseau du club.
 */
enum Period: string
{
    case Day = 'jour';
    case Week = 'semaine';
    case Month = 'mois';

    public function start(CarbonImmutable $now): CarbonImmutable
    {
        return match ($this) {
            self::Day => $now->startOfDay(),
            self::Week => $now->startOfWeek(CarbonImmutable::MONDAY),
            self::Month => $now->startOfMonth(),
        };
    }

    /**
     * Périodes de comparaison, au même moment : le même jour des 4 semaines passées, la semaine
     * passée, le mois passé.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function comparisons(CarbonImmutable $now): array
    {
        $start = $this->start($now);
        $elapsed = (int) $start->diffInSeconds($now);

        return match ($this) {
            self::Day => array_map(fn (int $w): array => [$start->subWeeks($w), $now->subWeeks($w)], [1, 2, 3, 4]),
            self::Week => [[$start->subWeek(), $now->subWeek()]],
            self::Month => [[$start->subMonthNoOverflow(), $start->subMonthNoOverflow()->addSeconds($elapsed)]],
        };
    }
}
