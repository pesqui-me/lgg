<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/** Un point d'accès en plus du poste d'accueil : borne sur tablette, ou tourniquet. */
enum PointKind: string
{
    case Kiosk = 'kiosk';
    case Turnstile = 'turnstile';
}
