<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Clients\Enums\Gender;
use App\Modules\Clients\Enums\ImportField;
use Carbon\CarbonImmutable;

/**
 * Lit les valeurs d'une cellule importée comme on les tape dans un tableur : dates à la française
 * ou en nombre de jours Excel, genre en toutes lettres, « NOM Prénoms » dans une seule colonne.
 */
final class ImportValues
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

    private const array GENDERS = [
        'f' => Gender::Female, 'femme' => Gender::Female, 'feminin' => Gender::Female, 'female' => Gender::Female,
        'woman' => Gender::Female, 'w' => Gender::Female, 'weiblich' => Gender::Female, 'frau' => Gender::Female,
        'mujer' => Gender::Female, 'femenino' => Gender::Female, 'mme' => Gender::Female, 'madame' => Gender::Female,
        'mlle' => Gender::Female, 'mademoiselle' => Gender::Female, '女' => Gender::Female, '女性' => Gender::Female,
        'm' => Gender::Male, 'h' => Gender::Male, 'homme' => Gender::Male, 'masculin' => Gender::Male,
        'male' => Gender::Male, 'man' => Gender::Male, 'mann' => Gender::Male, 'mannlich' => Gender::Male,
        'hombre' => Gender::Male, 'masculino' => Gender::Male, 'mr' => Gender::Male, 'monsieur' => Gender::Male,
        '男' => Gender::Male, '男性' => Gender::Male,
        'x' => Gender::Other, 'autre' => Gender::Other, 'other' => Gender::Other, 'divers' => Gender::Other,
        'd' => Gender::Other, 'otro' => Gender::Other, 'otra' => Gender::Other, '其他' => Gender::Other,
    ];

    /**
     * Date d'une cellule : null si vide, false si illisible.
     * « 04/03/1995 » se lit jour puis mois (sauf si le mois dépasse 12), « 34762 » en jours Excel.
     */
    public static function date(string $raw): CarbonImmutable|false|null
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

            return self::ymd(self::year($m[3]), $month, $day);
        }

        // « 4 mars 1995 », « 4-mar-95 », « March 4, 1995 ».
        $words = ImportField::simplify($raw);
        if (preg_match('/^(\d{1,2})(?:er)? (\p{L}+) (\d{2}|\d{4})$/u', $words, $m) === 1 && isset(self::MONTHS[$m[2]])) {
            return self::ymd(self::year($m[3]), self::MONTHS[$m[2]], (int) $m[1]);
        }
        if (preg_match('/^(\p{L}+) (\d{1,2}) (\d{4})$/u', $words, $m) === 1 && isset(self::MONTHS[$m[1]])) {
            return self::ymd((int) $m[3], self::MONTHS[$m[1]], (int) $m[2]);
        }

        return false;
    }

    public static function gender(string $raw): Gender|false|null
    {
        $simple = ImportField::simplify($raw);

        return $simple === '' ? null : (self::GENDERS[$simple] ?? false);
    }

    /**
     * « DOSSOU Awa Grâce » → [« Awa Grâce », « DOSSOU »]. Les mots écrits en majuscules forment le nom ;
     * sinon le premier mot est le nom (« Nom et prénoms »), ou le dernier pour « Prénom et nom ».
     *
     * @return array{0: string, 1: string} prénom, nom
     */
    public static function splitName(string $full, bool $firstNameFirst = false): array
    {
        $words = preg_split('/\s+/u', trim($full), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) < 2) {
            return ['', $words[0] ?? ''];
        }

        $upper = [];
        $other = [];
        foreach ($words as $word) {
            $isUpper = mb_strlen($word) >= 2 && preg_match('/\p{Lu}/u', $word) === 1 && mb_strtoupper($word) === $word;
            if ($isUpper) {
                $upper[] = $word;
            } else {
                $other[] = $word;
            }
        }
        if ($upper !== [] && $other !== []) {
            return [implode(' ', $other), implode(' ', $upper)];
        }

        if ($firstNameFirst) {
            $last = array_pop($words);

            return [implode(' ', $words), (string) $last];
        }
        $last = array_shift($words);

        return [implode(' ', $words), (string) $last];
    }

    /**
     * Deux noms désignent la même personne s'ils partagent deux mots (« SOSSA Edwige » et
     * « Edwige Sossa-Ahyi »), ou tous les mots du plus court, dont un mot de chaque nom de
     * famille (« Marie Claire DOSSOU » n'est pas « Marie Claire AGBO »). Un téléphone ou un
     * e-mail commun ne suffit pas : une famille partage souvent un numéro.
     */
    public static function sameName(string $firstA, string $lastA, string $firstB, string $lastB): bool
    {
        $words = static fn (string $text): array => array_values(array_unique(array_filter(
            explode(' ', ImportField::simplify($text)),
            static fn (string $word): bool => $word !== '',
        )));
        $a = $words($firstA.' '.$lastA);
        $b = $words($firstB.' '.$lastB);
        if ($a === [] || $b === []) {
            return false;
        }

        return count(array_intersect($a, $b)) >= min(2, count($a), count($b))
            && array_intersect($words($lastA), $b) !== []
            && array_intersect($words($lastB), $a) !== [];
    }

    /**
     * « Étudiant, Coaching perso ; VIP » → les trois étiquettes.
     *
     * @return list<string>
     */
    public static function list(string $raw): array
    {
        return array_values(array_filter(
            array_map(trim(...), preg_split('/[,;|\/]+/u', $raw) ?: []),
            fn (string $part): bool => $part !== '',
        ));
    }

    private static function year(string $digits): int
    {
        if (strlen($digits) === 4) {
            return (int) $digits;
        }
        $short = (int) $digits;

        return $short <= ((int) CarbonImmutable::now()->format('y')) ? 2000 + $short : 1900 + $short;
    }

    private static function ymd(int $year, int $month, int $day): CarbonImmutable|false
    {
        if ($year < 1900 || $year > 2100 || ! checkdate($month, $day, $year)) {
            return false;
        }

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC') ?? false;
    }
}
