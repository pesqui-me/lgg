<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/**
 * Comment le client a connu le club : sert aux chiffres du gérant, jamais obligatoire.
 */
enum ClientSource: string
{
    case Friend = 'friend';
    case Social = 'social';
    case Poster = 'poster';
    case WalkIn = 'walk_in';
    case Website = 'website';
    case Other = 'other';
}
