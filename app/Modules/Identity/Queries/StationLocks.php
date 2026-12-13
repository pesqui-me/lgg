<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\Station;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Codes de poste faux : 5 erreurs bloquent la personne 5 minutes sur ce poste (critère de
 * sécurité du module 0). Le gérant peut la débloquer tout de suite.
 */
final readonly class StationLocks
{
    public const int MAX_ATTEMPTS = 5;

    public const int LOCK_SECONDS = 300;

    public static function key(int $stationId, int $staffId): string
    {
        return 'identity:station-pin:'.$stationId.':'.$staffId;
    }

    public function isLocked(int $stationId, int $staffId): bool
    {
        return RateLimiter::tooManyAttempts(self::key($stationId, $staffId), self::MAX_ATTEMPTS);
    }

    public function secondsLeft(int $stationId, int $staffId): int
    {
        return RateLimiter::availableIn(self::key($stationId, $staffId));
    }

    /** Erreurs restantes avant blocage. */
    public function hit(int $stationId, int $staffId): int
    {
        $attempts = RateLimiter::hit(self::key($stationId, $staffId), self::LOCK_SECONDS);

        return max(0, self::MAX_ATTEMPTS - $attempts);
    }

    public function clear(int $stationId, int $staffId): void
    {
        RateLimiter::clear(self::key($stationId, $staffId));
    }

    /** La personne est-elle bloquée sur au moins un poste ? */
    public function isLockedAnywhere(Staff $staff): bool
    {
        foreach ($this->stationIds() as $stationId) {
            if ($this->isLocked($stationId, $staff->id)) {
                return true;
            }
        }

        return false;
    }

    /** Débloque la personne sur tous les postes. */
    public function clearEverywhere(Staff $staff): void
    {
        foreach ($this->stationIds() as $stationId) {
            $this->clear($stationId, $staff->id);
        }
    }

    /**
     * @return list<int>
     */
    private function stationIds(): array
    {
        /** @var list<int> $ids */
        $ids = Station::query()->withoutGlobalScope('branch')->whereNull('revoked_at')->pluck('id')->all();

        return $ids;
    }
}
