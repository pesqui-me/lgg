<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/**
 * Ce que dit une ligne du journal des passages.
 */
enum PassageKind: string
{
    case In = 'in';
    case Out = 'out';
    /** Client connu, pas laissé entrer (le motif est dans reason). */
    case Refused = 'refused';
    /** Carte ou code qui ne correspond à aucune fiche. */
    case Unknown = 'unknown';
}
