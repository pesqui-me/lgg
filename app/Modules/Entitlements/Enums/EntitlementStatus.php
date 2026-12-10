<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

/**
 * Statut d'un droit à une date donnée. Jamais stocké : calculé à partir des faits.
 */
enum EntitlementStatus: string
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Paused = 'paused';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Scheduled => 'info',
            self::Paused => 'warning',
            self::Expired, self::Cancelled => 'neutral',
        };
    }

    /** Le client peut entrer (contrôle d'accès, phase 6). */
    public function grantsAccess(): bool
    {
        return $this === self::Active;
    }
}
