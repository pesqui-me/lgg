<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

/** Où en sont des jours offerts : lu sur les dates de la ligne, jamais enregistré. */
enum GiftStatus: string
{
    case Pending = 'pending';
    case Granted = 'granted';
    case Refused = 'refused';
    case Withdrawn = 'withdrawn';
}
