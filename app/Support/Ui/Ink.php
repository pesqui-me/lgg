<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * Couleur du texte posé sur un fond de couleur choisi par la direction (convention, marque) :
 * noir ou blanc, celui qui contraste le plus (luminance relative WCAG, seuil 0,179).
 */
final readonly class Ink
{
    public const string DARK = '#1d1d1b';

    public const string LIGHT = '#ffffff';

    public static function on(string $hex): string
    {
        if (preg_match('/^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', trim($hex), $m) !== 1) {
            return self::DARK;
        }
        $lin = function (string $channel): float {
            $c = hexdec($channel) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $luminance = 0.2126 * $lin($m[1]) + 0.7152 * $lin($m[2]) + 0.0722 * $lin($m[3]);

        return $luminance > 0.179 ? self::DARK : self::LIGHT;
    }
}
