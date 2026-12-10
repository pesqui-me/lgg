<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;

/**
 * Dates vues depuis la succursale : la base est en UTC, l'écran dans le fuseau du club.
 */
final readonly class BranchClock
{
    public function __construct(private Branches $branches) {}

    public function timezone(?int $branchId): string
    {
        return ($branchId !== null ? $this->branches->timezone($branchId) : null) ?? (string) config('app.timezone');
    }

    /** Aujourd'hui dans la succursale (AAAA-MM-JJ). */
    public function today(?int $branchId): string
    {
        return CarbonImmutable::now($this->timezone($branchId))->toDateString();
    }

    /**
     * Début et fin (exclue) d'une journée locale, en UTC.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function dayRange(string $day, ?int $branchId): array
    {
        $start = CarbonImmutable::parse($day, $this->timezone($branchId))->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }

    public function local(CarbonImmutable $moment, ?int $branchId): CarbonImmutable
    {
        return $moment->setTimezone($this->timezone($branchId));
    }
}
