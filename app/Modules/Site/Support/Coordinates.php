<?php

declare(strict_types=1);

namespace App\Modules\Site\Support;

/**
 * Position d'un club, collée depuis Google Maps (« 6.4174, 2.3424 ») ou tirée d'un lien
 * (« …/@6.4174,2.3424,17z »). Gardée en texte, 6 décimales au plus : pas de flottant.
 */
final class Coordinates
{
    /**
     * @return array{string, string}|null [latitude, longitude]
     */
    public static function parse(string $typed): ?array
    {
        $typed = trim($typed);
        if ($typed === '') {
            return null;
        }
        $number = '(-?\d{1,3}(?:[.,]\d+)?)';
        if (preg_match('/@'.$number.','.$number.'/', $typed, $m) !== 1
            && preg_match('/^'.$number.'\s*[,;\s]\s*'.$number.'$/', $typed, $m) !== 1) {
            return null;
        }
        $lat = self::clean($m[1]);
        $lng = self::clean($m[2]);
        if (abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        return [$lat, $lng];
    }

    private static function clean(string $value): string
    {
        $value = str_replace(',', '.', $value);
        if (str_contains($value, '.')) {
            [$int, $dec] = explode('.', $value, 2);

            return $int.'.'.substr($dec, 0, 6);
        }

        return $value;
    }
}
