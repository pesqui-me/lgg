<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Access\Models\OpeningHour;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;

/**
 * Les horaires d'ouverture d'une salle, jour par jour : 6 h – 22 h tous les jours tant que la
 * direction n'a rien réglé. « 24:00 » = jusqu'à minuit.
 */
final readonly class OpeningHours
{
    public const string OPENS = '06:00';

    public const string CLOSES = '22:00';

    public function __construct(private Branches $branches) {}

    /**
     * @return list<array{day: int, open: bool, from: string, to: string}> du lundi (1) au dimanche (7)
     */
    public function week(int $branchId): array
    {
        $rows = OpeningHour::query()->withoutGlobalScope('branch')->where('branch_id', $branchId)->get()->keyBy('weekday');
        $week = [];
        foreach (range(1, 7) as $day) {
            $row = $rows->get($day);
            $week[] = $row instanceof OpeningHour
                ? ['day' => $day, 'open' => $row->is_open, 'from' => $row->opens, 'to' => $row->closes]
                : ['day' => $day, 'open' => true, 'from' => self::OPENS, 'to' => self::CLOSES];
        }

        return $week;
    }

    /** La salle est-elle ouverte à cet instant (heure locale de la salle) ? */
    public function isOpen(int $branchId, CarbonImmutable $at): bool
    {
        $local = $at->setTimezone($this->branches->timezone($branchId) ?? (string) config('app.timezone'));
        $day = $this->week($branchId)[$local->isoWeekday() - 1];
        $minute = $local->hour * 60 + $local->minute;

        return $day['open'] && $minute >= self::minutes($day['from']) && $minute < self::minutes($day['to']);
    }

    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [1 => '0']);

        return $h * 60 + $m;
    }
}
