<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/** D'où vient un accord : dit au comptoir, coché sur la pré-inscription, ou plus tard l'espace client. */
enum ConsentSource: string
{
    case Desk = 'desk';
    case PreRegistration = 'pre_registration';
    case Client = 'client';
}
