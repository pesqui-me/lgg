<?php

declare(strict_types=1);

namespace App\Support\Notifications;

enum Timing: string
{
    case Immediate = 'immediate';
    /** Au plus un message par période (minutes de la règle). */
    case Grouped = 'grouped';
    /** Dans le résumé du soir (réglage notifications.digest_at de la succursale). */
    case DailyDigest = 'daily_digest';
}
