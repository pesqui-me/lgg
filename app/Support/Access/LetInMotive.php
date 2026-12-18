<?php

declare(strict_types=1);

namespace App\Support\Access;

/**
 * Pourquoi l'accueil a laissé entrer un client sans droit d'accès.
 */
enum LetInMotive: string
{
    case Renews = 'renews';
    case PaysOnExit = 'pays_on_exit';
    case Guest = 'guest';
    case Other = 'other';
}
