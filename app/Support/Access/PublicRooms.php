<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/**
 * Les salles vues du site public : horaires, ouverte maintenant, affluence sans chiffres.
 */
interface PublicRooms
{
    /**
     * Les horaires de la semaine, du lundi (1) au dimanche (7).
     *
     * @return list<array{day: int, open: bool, from: string, to: string}>
     */
    public function week(int $branchId): array;

    public function status(int $branchId, ?CarbonImmutable $now = null): RoomStatus;

    public function crowd(int $branchId, ?CarbonImmutable $now = null): RoomCrowd;
}
