<?php

declare(strict_types=1);

namespace App\Modules\Licensing\Exceptions;

use RuntimeException;

final class InvalidLicence extends RuntimeException
{
    public static function malformed(): self
    {
        return new self('Clé de licence illisible.');
    }

    public static function badSignature(): self
    {
        return new self('Signature de licence invalide.');
    }

    public static function missingPublicKey(): self
    {
        return new self('Clé publique de licence absente de la configuration.');
    }
}
