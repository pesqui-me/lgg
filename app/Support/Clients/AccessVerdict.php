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
    /** Abonné dans une autre salle, sans visite permise (ou plus de visite ce mois-ci). */
    case Elsewhere = 'elsewhere';
    /** Un droit valable, mais la formule n'ouvre pas à cette heure (heures creuses…). */
    case OffHours = 'off_hours';
    case Scheduled = 'scheduled';
    case Expired = 'expired';
    case None = 'none';

    public function allowed(): bool
    {
        return $this === self::Allowed;
    }
}
