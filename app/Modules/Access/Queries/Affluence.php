<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\Passage;
use Carbon\CarbonImmutable;

/**
 * L'affluence d'une salle : les entrées heure par heure aujourd'hui, à côté d'un jour habituel
 * (moyenne des 4 mêmes jours de la semaine d'avant). Les heures se lisent dans le fuseau de la
 * salle ; les entrées annulées ne comptent pas.
 */
final readonly class Affluence
{
    /** Semaines comparées pour « un jeudi habituel ». */
    public const int WEEKS = 4;

    public function __construct(private Room $room) {}

    /**
     * @return array{hours: list<array{h: int, today: int|null, usual: float}>, today: int, usual: int, busiest: int|null}
     */
    public function day(int $branchId, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $zone = $this->room->timezone($branchId);
        $local = $now->setTimezone($zone);
        $start = $local->startOfDay();

        $today = array_fill(0, 24, 0);
        $usual = array_fill(0, 24, 0);
        $days = [$start];
        for ($w = 1; $w <= self::WEEKS; $w++) {
            $days[] = $start->subWeeks($w);
        }
        foreach ($days as $i => $day) {
            $times = Passage::query()->withoutGlobalScope('branch')
                ->where('branch_id', $branchId)
                ->where('kind', PassageKind::In->value)
                ->whereNull('cancelled_at')
                ->whereBetween('happened_at', [$day->utc(), $day->addDay()->utc()])
                ->pluck('happened_at');
            foreach ($times as $at) {
                $hour = (int) CarbonImmutable::parse((string) $at, 'UTC')->setTimezone($zone)->format('G');
                if ($i === 0) {
                    $today[$hour]++;
                } else {
                    $usual[$hour]++;
                }
            }
        }

        $used = array_keys(array_filter(array_map(fn (int $a, int $b): int => $a + $b, $today, $usual)));
        $from = $used === [] ? 6 : min(6, min($used));
        $to = $used === [] ? 22 : max(21, max($used));
        $nowHour = (int) $local->format('G');
        $hours = [];
        for ($h = $from; $h <= $to; $h++) {
            $hours[] = ['h' => $h, 'today' => $h > $nowHour ? null : $today[$h], 'usual' => round($usual[$h] / self::WEEKS, 1)];
        }
        $busiest = max($usual) > 0 ? (int) array_search(max($usual), $usual, true) : null;

        return [
            'hours' => $hours,
            'today' => array_sum($today),
            'usual' => (int) round(array_sum($usual) / self::WEEKS),
            'busiest' => $busiest,
        ];
    }
}
