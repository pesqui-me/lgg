<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/**
 * Où en est une pièce ce jour-là, calculé depuis sa date d'expiration (jamais stocké).
 */
enum DocumentState: string
{
    case Valid = 'valid';
    case Expiring = 'expiring';
    case Expired = 'expired';
    case Undated = 'undated';

    /** Ton de la pastille, comme ailleurs dans l'interface. */
    public function tone(): string
    {
        return match ($this) {
            self::Valid => 'success',
            self::Expiring => 'warning',
            self::Expired => 'danger',
            self::Undated => 'neutral',
        };
    }
}
