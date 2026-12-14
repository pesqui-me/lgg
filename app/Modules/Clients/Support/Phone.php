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

    /**
     * Ajoute l'indicatif réglé (« +229 ») à un numéro saisi sans indicatif.
     * Un numéro qui commence par « + » ou « 00 » est gardé tel quel.
     */
    public static function withPrefix(?string $raw, string $prefix): ?string
    {
        $clean = self::clean($raw);
        $prefixDigits = (string) preg_replace('/\D+/', '', $prefix);
        if ($clean === null || str_starts_with($clean, '+') || $prefixDigits === '') {
            return $clean;
        }

        return '+'.$prefixDigits.$clean;
    }

    /** « +2290197000001 » → « +229 01 97 00 00 01 » (indicatif réglé, puis paires de chiffres). */
    public static function display(?string $clean, string $prefix = ''): string
    {
        if ($clean === null || $clean === '') {
            return '';
        }
        // Les fiches anciennes gardent parfois des espaces ou des tirets : on ne garde que « + » et les chiffres.
        $clean = (str_starts_with(ltrim($clean), '+') ? '+' : '').preg_replace('/\D+/', '', $clean);
        $prefixDigits = (string) preg_replace('/\D+/', '', $prefix);
        $head = '';
        $rest = ltrim($clean, '+');
        if (str_starts_with($clean, '+') && $prefixDigits !== '' && str_starts_with($rest, $prefixDigits)) {
            $head = '+'.$prefixDigits.' ';
            $rest = substr($rest, strlen($prefixDigits));
        } elseif (str_starts_with($clean, '+')) {
            $head = '+';
        }

        return $head.trim(chunk_split($rest, 2, ' '));
    }

    /** Le numéro sans l'indicatif réglé, pour le champ qui l'affiche déjà à côté (« +22901… » → « 01… »). */
    public static function local(?string $clean, string $prefix): string
    {
        $clean = (string) $clean;
        $prefixDigits = (string) preg_replace('/\D+/', '', $prefix);

        return $prefixDigits !== '' && str_starts_with($clean, '+'.$prefixDigits)
            ? substr($clean, strlen($prefixDigits) + 1)
            : $clean;
    }

    public static function key(?string $raw): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $raw);

        return strlen($digits) < 6 ? null : substr($digits, -8);
    }
}
