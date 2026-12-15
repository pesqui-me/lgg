<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Le gérant confirme un geste à l'accueil avec son code de poste : il doit avoir le droit de le
 * faire dans cette succursale. Cinq codes faux bloquent ses confirmations 5 minutes (comme
 * l'ouverture du poste), pour qu'on ne devine pas son code au comptoir.
 */
final readonly class CheckApprovalPin
{
    public const int MAX_ATTEMPTS = 5;

    public const int LOCK_SECONDS = 300;

    public function __construct(private StaffAccess $access) {}

    public static function key(int $staffId): string
    {
        return 'identity:approval-pin:'.$staffId;
    }

    /**
     * @throws StationRefused
     */
    public function handle(int $staffId, string $pin, int $branchId, string $ability): Staff
    {
        $permission = Permission::tryFrom($ability);
        $staff = Staff::query()->find($staffId);
        if ($permission === null || $staff === null || $staff->station_pin === null || ! $this->access->allows($staff, $permission, $branchId)) {
            throw StationRefused::because('approval_not_allowed');
        }

        $key = self::key($staff->id);
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw StationRefused::because('approval_locked', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]);
        }
        if (! Hash::check(trim($pin), $staff->station_pin)) {
            $left = max(0, self::MAX_ATTEMPTS - RateLimiter::hit($key, self::LOCK_SECONDS));

            throw $left === 0
                ? StationRefused::because('approval_locked', ['minutes' => (int) ceil(self::LOCK_SECONDS / 60)])
                : StationRefused::because('wrong_pin', ['count' => $left]);
        }
        RateLimiter::clear($key);

        return $staff;
    }
}
