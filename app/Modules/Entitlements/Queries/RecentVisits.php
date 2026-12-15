<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;

/**
 * Les venues de plusieurs clients d'un coup, pour les listes de Relances : jours venus sur les
 * 30 derniers jours, sur les 30 d'avant (« vient moins »), et le dernier jour venu. Les jours se
 * comptent dans le fuseau de la succursale ; les entrées annulées ne comptent pas.
 */
final readonly class RecentVisits
{
    public const int DAYS = 30;

    public function __construct(private BranchToday $today, private Branches $branches) {}

    /**
     * @param  list<int>  $personIds
     * @return array<int, array{recent: int, before: int, last: CarbonImmutable|null}>
     */
    public function for(array $personIds, int $branchId): array
    {
        if ($personIds === []) {
            return [];
        }

        $zone = $this->branches->timezone($branchId) ?? (string) config('app.timezone');
        $today = $this->today->handle($branchId)->toDateString();
        $recentFrom = CarbonImmutable::parse($today)->subDays(self::DAYS - 1)->toDateString();
        $beforeFrom = CarbonImmutable::parse($today)->subDays(2 * self::DAYS - 1);

        /** @var array<int, array<string, true>> $days */
        $days = [];
        EntitlementEntry::query()->withoutGlobalScope('branch')
            ->whereIn('person_id', $personIds)
            ->whereNull('undone_at')
            ->where('entered_at', '>=', CarbonImmutable::parse($beforeFrom->toDateString(), $zone)->utc())
            ->get(['person_id', 'entered_at'])
            ->each(function (EntitlementEntry $entry) use (&$days, $zone): void {
                $days[$entry->person_id][$entry->entered_at->setTimezone($zone)->toDateString()] = true;
            });

        $last = EntitlementEntry::query()->withoutGlobalScope('branch')
            ->whereIn('person_id', $personIds)
            ->whereNull('undone_at')
            ->groupBy('person_id')
            ->selectRaw('person_id, max(entered_at) as last_at')
            ->pluck('last_at', 'person_id');

        $visits = [];
        foreach ($personIds as $personId) {
            $came = array_keys($days[$personId] ?? []);
            $recent = count(array_filter($came, fn (string $day): bool => $day >= $recentFrom));
            $at = $last->get($personId);
            $visits[$personId] = [
                'recent' => $recent,
                'before' => count($came) - $recent,
                'last' => $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC')->setTimezone($zone)->startOfDay(),
            ];
        }

        return $visits;
    }

    /** Moitié moins de venues que le mois d'avant, pour un habitué (4 venues au moins). */
    public static function comesLess(int $recent, int $before): bool
    {
        return $before >= 4 && $recent * 2 <= $before;
    }
}
