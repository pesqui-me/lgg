<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\StaffPassage;
use Carbon\CarbonImmutable;

/**
 * L'équipe d'une salle aujourd'hui : chaque personne passée au badge, son arrivée, son départ
 * (ou « encore là »), et le temps de présence du jour (plusieurs passages s'additionnent).
 */
final readonly class Team
{
    public function __construct(private Room $room) {}

    /**
     * @return list<array{staff: int, first: CarbonImmutable, last: CarbonImmutable|null, here: bool, minutes: int}>
     */
    public function today(int $branchId, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        [$from, $to] = $this->room->day($branchId, $now);
        $passages = StaffPassage::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->whereBetween('happened_at', [$from, $to])
            ->orderBy('happened_at')->orderBy('id')
            ->get();

        $team = [];
        foreach ($passages->groupBy('staff_id') as $staffId => $rows) {
            $minutes = 0;
            $open = null;
            $first = null;
            $last = null;
            foreach ($rows as $p) {
                /** @var StaffPassage $p */
                $first ??= $p->happened_at;
                if ($p->kind === PassageKind::In) {
                    $open = $p->happened_at;
                } else {
                    $last = $p->happened_at;
                    if ($open !== null) {
                        $minutes += (int) $open->diffInMinutes($p->happened_at);
                        $open = null;
                    }
                }
            }
            if ($open !== null) {
                $minutes += (int) $open->diffInMinutes(min($now, $to));
            }
            if ($first !== null) {
                $team[] = ['staff' => (int) $staffId, 'first' => $first, 'last' => $open === null ? $last : null, 'here' => $open !== null, 'minutes' => $minutes];
            }
        }
        usort($team, fn (array $a, array $b): int => [$b['here'], $a['first']->getTimestamp()] <=> [$a['here'], $b['first']->getTimestamp()]);

        return $team;
    }
}
