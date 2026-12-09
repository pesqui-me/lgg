<?php

declare(strict_types=1);

namespace App\Support\I18n;

/**
 * Traduction garantie en chaîne (__() peut renvoyer un tableau pour une clé de groupe).
 */
final class Translate
{
    /**
     * @param  array<string, string|int|float>  $replace
     */
    public static function text(string $key, array $replace = [], ?string $locale = null): string
    {
        $text = __($key, $replace, $locale);

        return is_string($text) ? $text : $key;
    }
}
