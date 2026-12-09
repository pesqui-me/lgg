<?php

declare(strict_types=1);

namespace App\Support\Notifications;

enum Importance: string
{
    case Info = 'info';
    /** Élément « à traiter » : reste dans l'onglet À traiter jusqu'à sa résolution. */
    case Action = 'action';
    /** Passe outre les heures calmes. */
    case Urgent = 'urgent';
}
