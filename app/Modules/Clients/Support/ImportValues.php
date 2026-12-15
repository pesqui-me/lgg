<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Clients\Enums\Gender;
use App\Modules\Clients\Enums\ImportField;
use App\Support\Spreadsheet\CellDate;
use Carbon\CarbonImmutable;

/**
 * Lit les valeurs d'une cellule importée comme on les tape dans un tableur : dates à la française
 * ou en nombre de jours Excel, genre en toutes lettres, « NOM Prénoms » dans une seule colonne.
 */
final class ImportValues
{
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
        // Une année sur deux chiffres : jusqu'à l'année en cours, 20xx ; au-delà, 19xx (naissance).
        return CellDate::parse($raw, (int) CarbonImmutable::now()->format('y'));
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
}
