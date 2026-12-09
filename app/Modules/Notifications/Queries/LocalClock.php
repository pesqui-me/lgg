<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;

/**
 * Heure locale d'une succursale (ou de l'organisation) : les dates sont en UTC en base
 * et lues dans le fuseau de la succursale (règle 9).
 */
final readonly class LocalClock
{
    public function __construct(
        private Branches $branches,
        private Settings $settings,
    ) {}

    public function timezone(?int $branchId): string
    {
        $timezone = $branchId === null ? null : $this->branches->timezone($branchId);

        return $timezone ?? (string) $this->settings->get('organization.timezone');
    }

    /**
     * Prochain instant (en UTC) où l'heure locale « HH:MM » est atteinte, à partir de $after.
     */
    public function nextOccurrence(string $time, ?int $branchId, CarbonImmutable $after): CarbonImmutable
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $time));
        $local = $after->setTimezone($this->timezone($branchId));
        $candidate = $local->setTime($hour, $minute);

        if ($candidate->lessThanOrEqualTo($local)) {
            $candidate = $candidate->addDay();
        }

        return $candidate->utc();
    }
}
