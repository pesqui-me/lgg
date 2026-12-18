<?php

declare(strict_types=1);

namespace App\Modules\Shell\Enums;

/**
 * Ce que dit un scan, et le son qui l'accompagne.
 */
enum ScanResult: string
{
    case Allowed = 'allowed';
    case Refused = 'refused';
    case Unknown = 'unknown';
    /** Pré-inscription faite sur le téléphone : à reprendre à l'accueil. */
    case Pending = 'pending';
    /** L'entrée vient d'être annulée : la séance du carnet est rendue. */
    case Undone = 'undone';
    /** Le client était en salle et repasse sa carte : sa sortie est notée. */
    case Exited = 'exited';
}
