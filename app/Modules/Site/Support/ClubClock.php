<?php

declare(strict_types=1);

namespace App\Modules\Site\Support;

use App\Support\Access\RoomCrowd;
use App\Support\Access\RoomStatus;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * Les heures d'un club dites comme on les dit : « Ouvert · ferme à 22 h », « Fermé · ouvre
 * demain à 6 h », « 6 h – 22 h ». Le français écrit « 22 h » ; les autres langues suivent l'usage
 * de leur langue (« 10:00 PM »).
 */
final class ClubClock
{
    public static function time(string $hhmm, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        if ($hhmm === '24:00') {
            return Translate::text('site::site.club_page.midnight', [], $locale);
        }
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [1 => '0']);
        if ($locale === 'fr') {
            return $m === 0 ? $h.' h' : $h.' h '.str_pad((string) $m, 2, '0', STR_PAD_LEFT);
        }

        return CarbonImmutable::today()->setTime($h, $m)->settings(['locale' => $locale])->isoFormat('LT');
    }

    /** « samedi 21 décembre à 17 h » (l'heure telle qu'elle est, déjà dans le fuseau voulu). */
    public static function moment(CarbonImmutable $local, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $day = $local->settings(['locale' => $locale])->isoFormat($locale === 'zh' ? 'M月D日 dddd' : 'dddd D MMMM');

        return Translate::text('site::site.club_page.moment', ['day' => $day, 'time' => self::time($local->format('H:i'), $locale)], $locale);
    }

    public static function range(string $from, string $to, ?string $locale = null): string
    {
        return self::time($from, $locale).' – '.self::time($to, $locale);
    }

    public static function dayName(int $isoDay, ?string $locale = null): string
    {
        $name = CarbonImmutable::parse('2026-01-05')->addDays($isoDay - 1)->settings(['locale' => $locale ?? app()->getLocale()])->isoFormat('dddd');

        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    /** Le jour au milieu d'une phrase : en minuscule, sauf en allemand où les noms gardent leur majuscule. */
    public static function dayInSentence(int $isoDay, ?string $locale = null): string
    {
        $name = self::dayName($isoDay, $locale);

        return ($locale ?? app()->getLocale()) === 'de' ? $name : mb_strtolower($name);
    }

    /** « Ouvert » / « Fermé » et la suite : jusqu'à quand, ou quand ça rouvre. */
    public static function status(RoomStatus $status, ?string $locale = null): string
    {
        $key = 'site::site.club_page.';
        if ($status->open) {
            return Translate::text($key.'closes_at', ['time' => self::time((string) $status->closesAt, $locale)], $locale);
        }
        if ($status->opensAt === null) {
            return Translate::text($key.'closed', [], $locale);
        }
        $time = self::time($status->opensAt, $locale);

        return match ($status->opensIn) {
            0 => Translate::text($key.'opens_today', ['time' => $time], $locale),
            1 => Translate::text($key.'opens_tomorrow', ['time' => $time], $locale),
            default => Translate::text($key.'opens_on', ['day' => self::dayInSentence((int) $status->opensDay, $locale), 'time' => $time], $locale),
        };
    }

    public static function crowd(RoomCrowd $crowd, ?string $locale = null): string
    {
        return Translate::text('site::site.club_page.crowd_'.$crowd->now, [], $locale);
    }
}
