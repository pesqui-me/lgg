<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Les groupes de clients que la liste propose en un toucher, selon leur droit d'accès dans la
 * succursale regardée. Un même client peut être dans « actifs » et « expirent bientôt ».
 */
enum ClientSegment: string
{
    /** Peut entrer aujourd'hui. */
    case Active = 'active';

    /** Peut entrer, mais son droit finit dans ENDING_DAYS jours au plus. */
    case Ending = 'ending';

    /** Son droit a fini il y a LAPSED_DAYS jours au plus, sans renouvellement : à relancer. */
    case Lapsed = 'lapsed';

    /** En pause aujourd'hui. */
    case Paused = 'paused';

    public const int ENDING_DAYS = 7;

    public const int LAPSED_DAYS = 30;
}
