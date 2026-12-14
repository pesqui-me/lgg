<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/** Que faire d'une ligne qui correspond à une fiche déjà dans NOGYM. */
enum DuplicateMode: string
{
    /** Ne pas toucher à la fiche existante : la ligne est écartée. */
    case Skip = 'skip';
    /** Remplir les champs vides de la fiche existante, sans rien écraser. */
    case Complete = 'complete';
}
