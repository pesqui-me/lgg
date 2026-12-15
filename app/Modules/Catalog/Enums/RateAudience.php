<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

/**
 * À qui s'adresse un tarif réservé.
 */
enum RateAudience: string
{
    /** Les membres d'une convention (badge sur la fiche client). */
    case Convention = 'convention';

    /** Sur pièce justificative à jour jointe à la fiche (carte étudiant…). */
    case Proof = 'proof';
}
