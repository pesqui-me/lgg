<?php

declare(strict_types=1);

namespace App\Support\Home;

/**
 * Les accueils de la gestion : chacun montre d'abord ce qui compte pour ce métier.
 */
enum HomeKind: string
{
    /** Accueil, caisse, coach, et toute session ouverte sur un poste partagé. */
    case Desk = 'desk';

    /** Gérant, ou admin qui regarde une succursale. */
    case Manager = 'manager';

    /** Admins (propriétaire, direction) sur la vue de toutes les succursales. */
    case Owner = 'owner';
}
