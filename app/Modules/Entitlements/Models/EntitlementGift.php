<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\GiftReason;
use App\Modules\Entitlements\Enums\GiftStatus;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Des jours offerts sur un abonnement : accordés par le gérant dans sa limite du mois, ou
 * demandés à la direction (en attente, puis accordés ou refusés, ou retirés).
 *
 * @property int $id
 * @property string $public_id
 * @property int $entitlement_id
 * @property int $person_id
 * @property int $branch_id
 * @property int $days
 * @property GiftReason $reason
 * @property string|null $detail
 * @property int|null $requested_by
 * @property CarbonImmutable|null $granted_on
 * @property CarbonImmutable|null $decided_at
 * @property int|null $decided_by
 * @property string|null $refusal
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Entitlement $entitlement
 */
final class EntitlementGift extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'entitlement_gifts';

    protected $fillable = ['entitlement_id', 'person_id', 'branch_id', 'days', 'reason', 'detail', 'requested_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Entitlement, $this>
     */
    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class)->withoutGlobalScope('branch');
    }

    public function status(): GiftStatus
    {
        return match (true) {
            $this->granted_on !== null => GiftStatus::Granted,
            $this->withdrawn_at !== null => GiftStatus::Withdrawn,
            $this->decided_at !== null => GiftStatus::Refused,
            default => GiftStatus::Pending,
        };
    }

    public function isPending(): bool
    {
        return $this->status() === GiftStatus::Pending;
    }

    /**
     * Les demandes qui attendent la direction.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('granted_on')->whereNull('decided_at')->whereNull('withdrawn_at');
    }

    /**
     * Les jours déjà offerts (la fin a reculé).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeGranted(Builder $query): Builder
    {
        return $query->whereNotNull('granted_on');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'reason' => GiftReason::class,
            'granted_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }
}
