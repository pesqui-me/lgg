<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/** Où en est une photo demandée au téléphone d'un collègue. Calculé, jamais stocké. */
enum RelayState: string
{
    case Waiting = 'waiting';
    case Received = 'received';
    case Collected = 'collected';
    case Expired = 'expired';
}
