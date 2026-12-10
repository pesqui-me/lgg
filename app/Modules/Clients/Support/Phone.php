<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

/**
 * Numéro de téléphone tel que saisi, nettoyé, et sa clé de rapprochement.
 * La clé (8 derniers chiffres) repère un même numéro écrit avec ou sans indicatif,
 * ou avec l'ancien format à 8 chiffres (Bénin : 97 00 00 00 → 01 97 00 00 00).
 */
final class Phone
{
    public static function clean(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        $plus = str_starts_with($raw, '+') || str_starts_with($raw, '00');
        $digits = (string) preg_replace('/\D+/', '', $raw);
        if (str_starts_with($raw, '00')) {
            $digits = substr($digits, 2);
        }

        return $digits === '' ? null : ($plus ? '+' : '').$digits;
    }

    public static function key(?string $raw): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $raw);

        return strlen($digits) < 6 ? null : substr($digits, -8);
    }
}
