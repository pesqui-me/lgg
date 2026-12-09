<?php

declare(strict_types=1);

namespace App\Modules\Licensing\Enums;

enum LicenceState: string
{
    /** Aucune clé installée, signature fausse, ou clé d'une autre installation. */
    case Invalid = 'invalid';
    case Active = 'active';
    /** Date de fin passée, encore dans les jours de grâce : tout fonctionne, alerte affichée. */
    case Grace = 'grace';
    /** Après la grâce : lecture seule, aucune donnée bloquée en lecture. */
    case ReadOnly = 'read_only';

    public function allowsWrites(): bool
    {
        return $this === self::Active || $this === self::Grace;
    }
}
