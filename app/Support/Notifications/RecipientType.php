<?php

declare(strict_types=1);

namespace App\Support\Notifications;

enum RecipientType: string
{
    /** Tous les membres ayant ce rôle (valeur = rôle). */
    case Role = 'role';
    /** Une personne nommée (valeur = id du membre du personnel). */
    case Staff = 'staff';
    /** La personne concernée par l'événement. */
    case Subject = 'subject';
}
