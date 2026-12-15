<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

use Normalizer;

/**
 * Un texte de cellule ramené à sa plus simple expression, pour comparer des en-têtes ou des
 * libellés tapés à la main : minuscules, sans accents, ponctuation en espaces, sans ce qui est
 * entre parenthèses (« Date de début (JJ/MM/AAAA) » → « date de debut »).
 */
final class CellText
{
    public static function simplify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = (string) preg_replace('/\(.*?\)|\[.*?\]|（.*?）/u', ' ', $text);
        $decomposed = class_exists(Normalizer::class) ? Normalizer::normalize($text, Normalizer::FORM_D) : $text;
        $text = (string) preg_replace('/\p{Mn}+/u', '', (string) $decomposed);
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim($text);
    }
}
