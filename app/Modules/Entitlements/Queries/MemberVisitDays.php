<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;

/**
 * Les jours où le client est venu, sur les derniers jours, dans le fuseau de la succursale de
 * chaque entrée (entrées annulées exclues).
 */
final readonly class MemberVisitDays
{
    public const int DAYS = 30;

    public function __construct(private Branches $branches) {}

    /**
     * Du plus ancien à aujourd'hui ; null si le client n'est jamais venu.
     *
     * @return array{days: array<string, bool>, count: int, first: CarbonImmutable, today: CarbonImmutable}|null
     */
    public function for(int $personId): ?array
    {
        $base = EntitlementEntry::query()->withoutGlobalScope('branch')->where('person_id', $personId)->whereNull('undone_at');
        if (! (clone $base)->exists()) {
            return null;
        }
        $zone = (string) config('app.timezone');
        $today = CarbonImmutable::now($zone)->startOfDay();
        $first = $today->subDays(self::DAYS - 1);
        $zones = [];
        $came = [];
        foreach ((clone $base)->where('entered_at', '>=', $first->subDay()->utc())->get(['branch_id', 'entered_at']) as $entry) {
            $zones[$entry->branch_id] ??= $this->branches->timezone($entry->branch_id) ?? $zone;
            $came[$entry->entered_at->setTimezone($zones[$entry->branch_id])->toDateString()] = true;
        }
        $days = [];
        for ($day = $first; $day->lte($today); $day = $day->addDay()) {
            $days[$day->toDateString()] = isset($came[$day->toDateString()]);
        }

        return ['days' => $days, 'count' => count(array_filter($days)), 'first' => $first, 'today' => $today];
    }
}
