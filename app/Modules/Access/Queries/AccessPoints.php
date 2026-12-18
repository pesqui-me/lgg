<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Access\Models\AccessPoint;

/** Les points d'accès d'une salle, et la borne qui se présente avec son jeton. */
final readonly class AccessPoints
{
    /**
     * @return list<AccessPoint>
     */
    public function forBranch(int $branchId): array
    {
        return array_values(AccessPoint::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->orderBy('id')
            ->get()
            ->all());
    }

    public function byToken(?string $token): ?AccessPoint
    {
        if ($token === null || strlen($token) < 32 || strlen($token) > 64) {
            return null;
        }

        return AccessPoint::query()->withoutGlobalScope('branch')->where('device_hash', hash('sha256', $token))->first();
    }

    public function find(string $publicId, int $branchId): ?AccessPoint
    {
        return AccessPoint::query()->withoutGlobalScope('branch')->where('branch_id', $branchId)->where('public_id', $publicId)->first();
    }
}
