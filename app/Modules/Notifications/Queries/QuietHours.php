<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;

/**
 * Heures calmes d'une personne (réglages de niveau personne). Pendant la plage, les messages
 * non urgents hors application attendent la fin de la plage.
 */
final readonly class QuietHours
{
    public function __construct(
        private Settings $settings,
        private LocalClock $clock,
    ) {}

    /**
     * Fin de la plage en cours (UTC), ou null si la personne n'est pas en heures calmes.
     */
    public function endsAt(int $staffId, ?int $branchId, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        if ($this->settings->get('notifications.quiet_enabled', $branchId, $staffId) !== true) {
            return null;
        }

        $now ??= CarbonImmutable::now();
        $start = (string) $this->settings->get('notifications.quiet_start', $branchId, $staffId);
        $end = (string) $this->settings->get('notifications.quiet_end', $branchId, $staffId);

        $local = $now->setTimezone($this->clock->timezone($branchId))->format('H:i');
        $inside = $start <= $end
            ? $local >= $start && $local < $end
            : $local >= $start || $local < $end;

        return $inside ? $this->clock->nextOccurrence($end, $branchId, $now) : null;
    }
}
