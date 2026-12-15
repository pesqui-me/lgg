<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Peut-on laisser entrer ce client ici aujourd'hui, et sinon pourquoi.
 */
enum AccessVerdict: string
{
    case Allowed = 'allowed';
    /** L'accès est bloqué par le gérant (badge prêté, comportement, impayé), quels que soient ses droits. */
    case Blocked = 'blocked';
    case Paused = 'paused';
    /** Un carnet encore valable, mais toutes ses séances sont utilisées. */
    case Exhausted = 'exhausted';
    case Elsewhere = 'elsewhere';
    case Scheduled = 'scheduled';
    case Expired = 'expired';
    case None = 'none';

    public function allowed(): bool
    {
        return $this === self::Allowed;
    }
}
