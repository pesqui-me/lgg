<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/**
 * Les invités venus récemment dans une salle, pour les relancer (Relances › Invités).
 */
interface GuestVisits
{
    /**
     * Le dernier passage de chaque invité ces $days derniers jours, du plus récent au plus ancien.
     *
     * @return list<array{guest: int, member: int, at: CarbonImmutable}>
     */
    public function recent(int $branchId, int $days = 30): array;
}
