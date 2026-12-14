<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

/**
 * Lien « wa.me » qui ouvre WhatsApp sur le numéro du client avec un message déjà écrit. Seulement
 * pour un numéro au format international : sans indicatif, on ne devine pas le pays.
 */
final class WhatsApp
{
    public static function link(?string $phone, string $message = ''): ?string
    {
        $phone = trim((string) $phone);
        if (! str_starts_with($phone, '+') && ! str_starts_with($phone, '00')) {
            return null;
        }
        $digits = ltrim((string) preg_replace('/\D/', '', $phone), '0');
        if (strlen($digits) < 8) {
            return null;
        }

        return 'https://wa.me/'.$digits.($message === '' ? '' : '?text='.rawurlencode($message));
    }
}
