<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PointDirection;
use App\Modules\Access\Enums\PointKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\AccessPoint;

/**
 * Réglages › Accès (direction) : ajoute un point d'accès à une salle, ou change son nom et son
 * sens. Une nouvelle borne reçoit aussitôt son code d'appairage.
 */
final readonly class SaveAccessPoint
{
    public const int MAX_PER_BRANCH = 10;

    public function __construct(private RenewPairing $pairing) {}

    public function handle(int $branchId, string $name, PointKind $kind, PointDirection $direction, ?int $by = null, ?AccessPoint $point = null): AccessPoint
    {
        $name = trim($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            throw AccessRefused::because('point_name');
        }
        if ($point === null) {
            $count = AccessPoint::query()->withoutGlobalScope('branch')->where('branch_id', $branchId)->count();
            if ($count >= self::MAX_PER_BRANCH) {
                throw AccessRefused::because('points_max', ['max' => self::MAX_PER_BRANCH]);
            }
            $point = new AccessPoint(['branch_id' => $branchId, 'kind' => $kind, 'created_by' => $by]);
        }
        $point->fill(['name' => $name, 'direction' => $direction])->save();

        if ($point->wasRecentlyCreated && $point->kind === PointKind::Kiosk) {
            $this->pairing->handle($point);
        }

        return $point;
    }
}
