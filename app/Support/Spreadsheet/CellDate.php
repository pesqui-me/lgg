<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

use Carbon\CarbonImmutable;
use Normalizer;

/**
 * Une date telle qu'on la tape dans un tableur : « 04/03/2026 » (jour puis mois, sauf si le mois
 * dépasse 12), « 2026-03-04 », « 20260304 », un nombre de jours Excel (« 46085 »), ou en toutes
 * lettres (« 4 mars 2026 », « March 4, 2026 »), en français, anglais, allemand ou espagnol.
 */
final class CellDate
{
    private const array MONTHS = [
        'janvier' => 1, 'janv' => 1, 'jan' => 1, 'january' => 1, 'januar' => 1, 'enero' => 1,
        'fevrier' => 2, 'fevr' => 2, 'fev' => 2, 'feb' => 2, 'february' => 2, 'februar' => 2, 'febrero' => 2,
        'mars' => 3, 'mar' => 3, 'march' => 3, 'marz' => 3, 'marzo' => 3,
        'avril' => 4, 'avr' => 4, 'apr' => 4, 'april' => 4, 'abril' => 4,
        'mai' => 5, 'may' => 5, 'mayo' => 5,
        'juin' => 6, 'jun' => 6, 'june' => 6, 'juni' => 6, 'junio' => 6,
        'juillet' => 7, 'juil' => 7, 'jul' => 7, 'july' => 7, 'juli' => 7, 'julio' => 7,
        'aout' => 8, 'aug' => 8, 'august' => 8, 'agosto' => 8,
        'septembre' => 9, 'sept' => 9, 'sep' => 9, 'september' => 9, 'septiembre' => 9,
        'octobre' => 10, 'oct' => 10, 'october' => 10, 'oktober' => 10, 'octubre' => 10,
        'novembre' => 11, 'nov' => 11, 'november' => 11, 'noviembre' => 11,
        'decembre' => 12, 'dec' => 12, 'december' => 12, 'dezember' => 12, 'diciembre' => 12,
    ];

    /**
     * Null si la cellule est vide, false si elle ne se lit pas comme une date.
     *
     * @param  int|null  $pivot  année sur deux chiffres : jusqu'à ce nombre, 20xx ; au-delà, 19xx
     *                           (une date de naissance) ; null : toujours 20xx (un abonnement)
     */
    public static function parse(string $raw, ?int $pivot = null): CarbonImmutable|false|null
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        // Nombre de jours depuis le 30 déc. 1899 (Excel). Une année seule (« 1995 ») ne suffit pas.
        if (preg_match('/^\d+(\.\d+)?$/', $raw) === 1 && ! preg_match('/^\d{8}$/', $raw)) {
            $days = (int) floor((float) $raw);
            if ($days >= 1900 && $days <= 2100 && ! str_contains($raw, '.')) {
                return false;
            }

            return $days >= 61 && $days <= 2958465
                ? CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')?->addDays($days) ?? false
                : false;
        }

        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[ T].*)?$/', $raw, $m) === 1) {
            return self::ymd((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $raw, $m) === 1) {
            return self::ymd((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2}|\d{4})(?:[ T].*)?$/', $raw, $m) === 1) {
            [$day, $month] = [(int) $m[1], (int) $m[2]];
            if ($month > 12 && $day <= 12) {
                [$day, $month] = [$month, $day];
            }

            return self::ymd(self::year($m[3], $pivot), $month, $day);
        }

        // « 4 mars 2026 », « 4-mar-26 », « March 4, 2026 ».
        $words = self::words($raw);
        if (preg_match('/^(\d{1,2})(?:er)? (\p{L}+) (\d{2}|\d{4})$/u', $words, $m) === 1 && isset(self::MONTHS[$m[2]])) {
            return self::ymd(self::year($m[3], $pivot), self::MONTHS[$m[2]], (int) $m[1]);
        }
        if (preg_match('/^(\p{L}+) (\d{1,2}) (\d{4})$/u', $words, $m) === 1 && isset(self::MONTHS[$m[1]])) {
            return self::ymd((int) $m[3], self::MONTHS[$m[1]], (int) $m[2]);
        }

        return false;
    }

    private static function words(string $raw): string
    {
        $text = mb_strtolower($raw);
        $decomposed = class_exists(Normalizer::class) ? Normalizer::normalize($text, Normalizer::FORM_D) : $text;
        $text = (string) preg_replace('/\p{Mn}+/u', '', (string) $decomposed);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }

    private static function year(string $digits, ?int $pivot): int
    {
        if (strlen($digits) === 4) {
            return (int) $digits;
        }
        $short = (int) $digits;

        return $pivot === null || $short <= $pivot ? 2000 + $short : 1900 + $short;
    }

    private static function ymd(int $year, int $month, int $day): CarbonImmutable|false
    {
        if ($year < 1900 || $year > 2100 || ! checkdate($month, $day, $year)) {
            return false;
        }

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC') ?? false;
    }
}
