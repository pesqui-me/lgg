<?php

declare(strict_types=1);

namespace App\Support\Ui;

use InvalidArgumentException;

/**
 * Code-barres Code 128 (jeux B et C), lu par toutes les douchettes. Les suites d'au moins quatre
 * chiffres passent en jeu C (deux chiffres par symbole) : le code reste court et se lit de plus
 * loin. Le dessin est un SVG en modules, mis à l'échelle par la page (carte, reçu, écran).
 */
final readonly class Code128
{
    /** Largeurs barre/espace de chaque symbole, de 0 à 105 ; 106 est l'arrêt. */
    private const array PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const int START_B = 104;

    private const int START_C = 105;

    private const int TO_B = 100;

    private const int TO_C = 99;

    private const int STOP = 106;

    /** Zone blanche exigée de chaque côté, en modules. */
    public const int QUIET = 10;

    /**
     * @param  list<int>  $symbols  valeurs des symboles, départ, contrôle et arrêt compris
     */
    private function __construct(public string $text, public array $symbols) {}

    public static function of(string $text): self
    {
        if ($text === '' || preg_match('/^[\x20-\x7E]+$/', $text) !== 1) {
            throw new InvalidArgumentException('Code 128 : caractères ASCII imprimables seulement.');
        }

        $symbols = [];
        $set = null;
        $length = strlen($text);
        $i = 0;
        while ($i < $length) {
            $run = strspn($text, '0123456789', $i);
            $toC = $run >= 4 || ($run === $length && $run % 2 === 0);
            if ($toC) {
                $symbols[] = $set === null ? self::START_C : ($set === 'C' ? null : self::TO_C);
                $set = 'C';
                $pairs = intdiv($run, 2);
                for ($p = 0; $p < $pairs; $p++, $i += 2) {
                    $symbols[] = (int) substr($text, $i, 2);
                }

                continue;
            }
            $symbols[] = $set === null ? self::START_B : ($set === 'B' ? null : self::TO_B);
            $set = 'B';
            $symbols[] = ord($text[$i]) - 32;
            $i++;
        }
        $symbols = array_values(array_filter($symbols, fn (?int $s): bool => $s !== null));

        $check = $symbols[0];
        foreach (array_slice($symbols, 1) as $position => $value) {
            $check += ($position + 1) * $value;
        }
        $symbols[] = $check % 103;
        $symbols[] = self::STOP;

        return new self($text, $symbols);
    }

    /** Largeur totale en modules, sans les zones blanches. */
    public function modules(): int
    {
        return 11 * (count($this->symbols) - 1) + 13;
    }

    /**
     * Les barres noires, en modules depuis le bord gauche (zones blanches non comprises).
     *
     * @return list<array{0: int, 1: int}> position et largeur
     */
    public function bars(): array
    {
        $bars = [];
        $x = 0;
        foreach ($this->symbols as $symbol) {
            foreach (str_split(self::PATTERNS[$symbol]) as $k => $width) {
                if ($k % 2 === 0) {
                    $bars[] = [$x, (int) $width];
                }
                $x += (int) $width;
            }
        }

        return $bars;
    }

    /** Chemin SVG des barres (hauteur 1, à étirer), zones blanches comprises dans la largeur. */
    public function path(): string
    {
        $d = '';
        foreach ($this->bars() as [$x, $w]) {
            $d .= 'M'.($x + self::QUIET).' 0h'.$w.'v1h-'.$w.'z';
        }

        return $d;
    }

    /** Largeur du dessin en modules, zones blanches comprises. */
    public function width(): int
    {
        return $this->modules() + 2 * self::QUIET;
    }
}
