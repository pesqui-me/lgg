<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Les jours qu'une fermeture a rendus à un abonnement.
 *
 * @property int $id
 * @property int $closure_id
 * @property int $entitlement_id
 * @property int $branch_id
 * @property int $days
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read BranchClosure $closure
 * @property-read Entitlement $entitlement
 */
final class BranchClosureRight extends Model
{
    use BelongsToBranch;

    protected $table = 'branch_closure_rights';

    protected $fillable = ['closure_id', 'entitlement_id', 'branch_id', 'days'];

    /**
     * @return BelongsTo<BranchClosure, $this>
     */
    public function closure(): BelongsTo
    {
        return $this->belongsTo(BranchClosure::class, 'closure_id')->withoutGlobalScope('branch');
    }

    /**
     * @return BelongsTo<Entitlement, $this>
     */
    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class)->withoutGlobalScope('branch');
    }

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
