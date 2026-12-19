<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Site\Models\SiteOrder;
use Carbon\CarbonImmutable;

/**
 * Réserver en ligne, payer à l'accueil : le délai de chaque club et sa date limite.
 */
final readonly class Reservations
{
    /** Heures pendant lesquelles une réservation tient (48 par défaut). */
    public const string HOURS = 'site.reservation_hours';

    public const int HOURS_MIN = 2;

    public const int HOURS_MAX = 168;

    public function __construct(private Settings $settings) {}

    public function hours(int $branchId): int
    {
        return max(self::HOURS_MIN, min(self::HOURS_MAX, (int) $this->settings->get(self::HOURS, $branchId)));
    }

    public function until(SiteOrder $order): ?CarbonImmutable
    {
        return $order->reservedUntil($this->hours($order->branch_id));
    }
}
