<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

/**
 * Où en est une promotion, calculé à partir de ses dates, de sa limite et de son arrêt : jamais
 * rangé en base.
 */
enum PromotionState: string
{
    case Scheduled = 'scheduled';
    case Running = 'running';
    /** Sa limite de ventes est atteinte avant la date de fin. */
    case Exhausted = 'exhausted';
    case Finished = 'finished';
    /** Arrêtée à la main avant la date de fin. */
    case Stopped = 'stopped';

    /** Encore à venir ou en cours : modifiable et arrêtable. */
    public function isLive(): bool
    {
        return $this === self::Scheduled || $this === self::Running;
    }

    /** Classes de la pastille d'état (palette Atelier). */
    public function tone(): string
    {
        return match ($this) {
            self::Running => 'bg-success-soft text-success',
            self::Scheduled => 'bg-brand-soft text-brand-ink',
            self::Exhausted => 'bg-warning-soft text-warning',
            self::Finished, self::Stopped => 'bg-surface-sunken text-ink-muted',
        };
    }
}
