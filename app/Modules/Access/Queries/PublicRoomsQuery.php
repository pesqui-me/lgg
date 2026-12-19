<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\Passage;
use App\Support\Access\PublicRooms;
use App\Support\Access\RoomCrowd;
use App\Support\Access\RoomStatus;
use Carbon\CarbonImmutable;

/**
 * Les salles vues du site public. L'affluence ne donne aucun chiffre : seulement un niveau,
 * calculé sur les places de la salle quand elles sont réglées, sinon sur les entrées de la
 * dernière heure comparées à l'habitude.
 */
final readonly class PublicRoomsQuery implements PublicRooms
{
    public function __construct(
        private OpeningHours $hours,
        private Affluence $affluence,
        private Room $room,
        private AccessRules $rules,
    ) {}

    public function week(int $branchId): array
    {
        return $this->hours->week($branchId);
    }

    public function status(int $branchId, ?CarbonImmutable $now = null): RoomStatus
    {
        $local = ($now ?? CarbonImmutable::now())->setTimezone($this->room->timezone($branchId));
        $week = $this->hours->week($branchId);
        $minute = $local->hour * 60 + $local->minute;
        $today = $week[$local->isoWeekday() - 1];

        if ($today['open'] && $minute >= OpeningHours::minutes($today['from']) && $minute < OpeningHours::minutes($today['to'])) {
            return new RoomStatus(true, closesAt: $today['to']);
        }
        if ($today['open'] && $minute < OpeningHours::minutes($today['from'])) {
            return new RoomStatus(false, opensAt: $today['from'], opensIn: 0, opensDay: $local->isoWeekday());
        }
        for ($in = 1; $in <= 7; $in++) {
            $day = $week[($local->isoWeekday() - 1 + $in) % 7];
            if ($day['open']) {
                return new RoomStatus(false, opensAt: $day['from'], opensIn: $in, opensDay: $day['day']);
            }
        }

        return new RoomStatus(false);
    }

    public function crowd(int $branchId, ?CarbonImmutable $now = null): RoomCrowd
    {
        $now ??= CarbonImmutable::now();
        $local = $now->setTimezone($this->room->timezone($branchId));
        $day = $this->affluence->day($branchId, $now);
        $nowHour = (int) $local->format('G');

        $peak = max(array_map(fn (array $h): float => $h['usual'], $day['hours']) ?: [0.0]);
        $hours = array_map(fn (array $h): array => [
            'h' => $h['h'],
            'level' => $peak > 0 ? (int) round($h['usual'] * 100 / $peak) : 0,
            'now' => $h['h'] === $nowHour,
        ], $day['hours']);

        return new RoomCrowd($this->level($branchId, $now, $day['hours'], $nowHour), $hours, $day['busiest'], $local->isoWeekday());
    }

    /**
     * @param  list<array{h: int, today: int|null, usual: float}>  $hours
     */
    private function level(int $branchId, CarbonImmutable $now, array $hours, int $nowHour): string
    {
        $capacity = $this->rules->capacity($branchId);
        if ($capacity > 0) {
            $share = count($this->room->inside($branchId, $now)) / $capacity;

            return $share < 0.4 ? RoomCrowd::CALM : ($share >= 0.75 ? RoomCrowd::BUSY : RoomCrowd::USUAL);
        }

        $lastHour = Passage::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('kind', PassageKind::In->value)
            ->whereNull('cancelled_at')
            ->whereBetween('happened_at', [$now->subHour()->utc(), $now->utc()])
            ->count();
        $usual = 0.0;
        foreach ($hours as $h) {
            if ($h['h'] === $nowHour) {
                $usual = $h['usual'];
            }
        }
        if ($usual < 1) {
            return $lastHour <= 2 ? RoomCrowd::CALM : RoomCrowd::BUSY;
        }
        $ratio = $lastHour / $usual;

        return $ratio < 0.75 ? RoomCrowd::CALM : ($ratio > 1.25 ? RoomCrowd::BUSY : RoomCrowd::USUAL);
    }
}
