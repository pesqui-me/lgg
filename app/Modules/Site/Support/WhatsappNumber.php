<?php

declare(strict_types=1);

namespace App\Modules\Site\Support;

/**
 * Numéro WhatsApp d'un club, au format international (« +229 01 96 12 34 56 » devient
 * « +2290196123456 »). L'indicatif du pays est exigé : wa.me ne sait pas le deviner.
 */
final class WhatsappNumber
{
    /** Le numéro au format +XXXXXXXX, ou null s'il n'est pas lisible. */
    public static function normalize(string $typed): ?string
    {
        $typed = trim($typed);
        if (str_starts_with($typed, '00')) {
            $typed = '+'.substr($typed, 2);
        }
        if (! str_starts_with($typed, '+') || preg_match('/^\+[\d\s.\-()]+$/', $typed) !== 1) {
            return null;
        }
        $digits = (string) preg_replace('/\D/', '', $typed);

        return strlen($digits) >= 8 && strlen($digits) <= 15 && $digits[0] !== '0' ? '+'.$digits : null;
    }

    /** Lien qui ouvre la conversation, avec un message déjà écrit. */
    public static function link(string $number, string $message): string
    {
        return 'https://wa.me/'.ltrim($number, '+').'?text='.rawurlencode($message);
    }
}
