<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * Ce qu'une formule donne à la porte : ses heures d'accès, ses visites dans une autre salle et ses
 * invités par mois.
 * Aucun créneau = toute heure d'ouverture.
 */
final readonly class OfferAccess
{
    public const int MAX_SLOTS = 4;

    public const int MAX_VISITS = 31;

    public const int MAX_GUESTS = 10;

    /**
     * @param  list<array{days: list<int>, from: string, to: string}>  $slots  jours ISO (1 = lundi), heures « HH:MM », « 24:00 » = minuit
     */
    public function __construct(
        public string $offerPublicId,
        public string $name,
        public array $slots,
        public int $visitsElsewhere,
        public bool $allBranches = false,
        /** Invités inclus par mois (0 = aucun). */
        public int $guestsPerMonth = 0,
    ) {}

    public function limited(): bool
    {
        return $this->slots !== [];
    }

    /** La formule ouvre-t-elle la porte à cette heure locale (fuseau de la salle) ? */
    public function opensAt(CarbonImmutable $local): bool
    {
        if ($this->slots === []) {
            return true;
        }
        $day = $local->isoWeekday();
        $minute = $local->hour * 60 + $local->minute;
        foreach ($this->slots as $slot) {
            if (in_array($day, $slot['days'], true) && $minute >= self::minutes($slot['from']) && $minute < self::minutes($slot['to'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * « 6 h – 9 h et 13 h – 17 h en semaine, toute la journée le week-end » : les créneaux des
     * mêmes jours sont regroupés. Vide = « Toute heure d'ouverture ».
     */
    public function describe(?string $locale = null): string
    {
        if ($this->slots === []) {
            return Translate::text('catalog::catalog.access.any_time', [], $locale);
        }
        /** @var array<string, array{days: list<int>, ranges: list<array{from: string, to: string}>}> $groups */
        $groups = [];
        foreach ($this->slots as $slot) {
            $days = $slot['days'];
            sort($days);
            $key = implode(',', $days);
            $groups[$key] ??= ['days' => $days, 'ranges' => []];
            $groups[$key]['ranges'][] = ['from' => $slot['from'], 'to' => $slot['to']];
        }

        return implode(', ', array_map(fn (array $group): string => self::groupText($group['days'], $group['ranges'], $locale), array_values($groups)));
    }

    /**
     * @param  array{days: list<int>, from: string, to: string}  $slot
     */
    public static function slotText(array $slot, ?string $locale = null): string
    {
        return self::groupText($slot['days'], [['from' => $slot['from'], 'to' => $slot['to']]], $locale);
    }

    /**
     * @param  list<int>  $days
     * @param  list<array{from: string, to: string}>  $ranges
     */
    private static function groupText(array $days, array $ranges, ?string $locale): string
    {
        sort($days);
        $when = match ($days) {
            [1, 2, 3, 4, 5, 6, 7] => Translate::text('catalog::catalog.access.days.all', [], $locale),
            [1, 2, 3, 4, 5] => Translate::text('catalog::catalog.access.days.week', [], $locale),
            [6, 7] => Translate::text('catalog::catalog.access.days.weekend', [], $locale),
            [1, 2, 3, 4, 5, 6] => Translate::text('catalog::catalog.access.days.mon_sat', [], $locale),
            default => Translate::text('catalog::catalog.access.days.list', [
                'list' => implode(', ', array_map(fn (int $d): string => Translate::text('catalog::catalog.access.days.short.'.$d, [], $locale), $days)),
            ], $locale),
        };
        if (count($ranges) === 1 && $ranges[0]['from'] === '00:00' && $ranges[0]['to'] === '24:00') {
            return Translate::text('catalog::catalog.access.all_day', ['days' => $when], $locale);
        }
        $times = array_map(fn (array $r): string => Translate::text('catalog::catalog.access.range', ['from' => self::hour($r['from'], $locale), 'to' => self::hour($r['to'], $locale)], $locale), $ranges);

        return Translate::text('catalog::catalog.access.slot', ['times' => implode(Translate::text('catalog::catalog.access.and', [], $locale), $times), 'days' => $when], $locale);
    }

    /** « 6 h », « 6 h 30 », « minuit ». */
    public static function hour(string $time, ?string $locale = null): string
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [1 => '0']);
        if ($h === 24 || ($h === 0 && $m === 0)) {
            return Translate::text('catalog::catalog.access.midnight', [], $locale);
        }

        return $m === 0
            ? Translate::text('catalog::catalog.access.hour', ['h' => $h], $locale)
            : Translate::text('catalog::catalog.access.hour_min', ['h' => $h, 'm' => sprintf('%02d', $m)], $locale);
    }

    /**
     * Les créneaux tels que rangés en base (JSON), nettoyés.
     *
     * @return list<array{days: list<int>, from: string, to: string}>
     */
    public static function slotsFrom(mixed $value): array
    {
        $slots = [];
        foreach (is_array($value) ? $value : [] as $slot) {
            if (! is_array($slot) || ! is_string($slot['from'] ?? null) || ! is_string($slot['to'] ?? null) || ! is_array($slot['days'] ?? null)) {
                continue;
            }
            $days = array_values(array_map(fn (mixed $d): int => is_numeric($d) ? (int) $d : 0, $slot['days']));
            $slots[] = ['days' => $days, 'from' => $slot['from'], 'to' => $slot['to']];
        }

        return $slots;
    }

    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [1 => '0']);

        return $h * 60 + $m;
    }
}
