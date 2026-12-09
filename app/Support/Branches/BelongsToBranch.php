<?php

declare(strict_types=1);

namespace App\Support\Branches;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cloisonnement par succursale (règle 6) : toute lecture est limitée à la succursale courante
 * et toute création reçoit son branch_id automatiquement.
 *
 * @mixin Model
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $query): void {
            $branchId = app(BranchContext::class)->id();
            if ($branchId !== null) {
                $query->where($query->qualifyColumn('branch_id'), $branchId);
            }
        });

        static::creating(function (Model $model): void {
            $branchId = app(BranchContext::class)->id();
            if ($branchId === null) {
                return;
            }

            $current = $model->getAttribute('branch_id');
            if ($current === null) {
                $model->setAttribute('branch_id', $branchId);
            } elseif ((int) $current !== $branchId) {
                throw OutsideCurrentBranch::forModel($model::class, (int) $current, $branchId);
            }
        });
    }
}
