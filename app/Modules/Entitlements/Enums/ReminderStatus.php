<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

enum ReminderStatus: string
{
    /** E-mail en file d'attente. */
    case Queued = 'queued';
    case Sent = 'sent';
    /** Pas d'adresse e-mail : l'accueil prévient le client sur WhatsApp, depuis Relances. */
    case NoEmail = 'no_email';
    /** Rappel coupé par la direction pour cette succursale ; l'équipe reste prévenue. */
    case Off = 'off';
    case Failed = 'failed';
}
