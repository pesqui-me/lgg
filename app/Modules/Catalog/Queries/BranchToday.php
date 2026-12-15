<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;

/**
 * Le jour vu depuis une succursale : un prix programmé au 1ᵉʳ janvier s'applique à minuit, heure du club.
 */
final readonly class BranchToday
{
    public function __construct(private Branches $branches) {}

    /** Aujourd'hui dans la succursale (AAAA-MM-JJ). Sans succursale : la première, sinon l'application. */
    public function day(?int $branchId = null): string
    {
        $branchId ??= $this->branches->activeIds()[0] ?? null;
        $timezone = ($branchId !== null ? $this->branches->timezone($branchId) : null) ?? (string) config('app.timezone');

        return CarbonImmutable::now($timezone)->toDateString();
    }

    /**
     * Aujourd'hui dans chaque succursale active, en une seule lecture.
     *
     * @return array<int, string>
     */
    public function days(): array
    {
        $days = [];
        foreach ($this->branches->directory() as $branch) {
            $days[$branch->id] = CarbonImmutable::now($branch->timezone)->toDateString();
        }

        return $days;
    }
}
