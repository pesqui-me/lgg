<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

/**
 * Ce qui a été tapé dans la barre de commande avant « Nouveau client » : un nom (« Kofi Mensah »)
 * ou un téléphone (« 97 00 00 12 »). Un code ou un numéro de vente n'en est pas un.
 */
final class TypedClient
{
    /** Un nom (lettres, espaces, apostrophes, traits d'union) ou un téléphone (au moins 6 chiffres). */
    public const string PATTERN = "/^(?:\\p{L}[\\p{L}\\s'’.-]*|[\\d\\s+().-]*(?:\\d[\\s+().-]*){6,})$/u";

    public static function isPhone(string $typed): bool
    {
        return preg_match_all('/\d/', $typed) >= 6 && preg_match('/^[\d\s+().-]+$/', $typed) === 1;
    }
}
