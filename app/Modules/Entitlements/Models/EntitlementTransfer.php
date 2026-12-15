<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\TransferReason;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un abonnement (ou un carnet) transféré par la direction : à une autre personne, ou dans une
 * autre salle. La succursale est celle de départ.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int $from_entitlement_id
 * @property int $to_entitlement_id
 * @property int $from_person_id
 * @property int $to_person_id
 * @property int $to_branch_id
 * @property int|null $days
 * @property int|null $sessions
 * @property TransferReason $reason
 * @property string|null $detail
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Entitlement $from
 * @property-read Entitlement $to
 */
final class EntitlementTransfer extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'entitlement_transfers';

    protected $fillable = ['branch_id', 'from_entitlement_id', 'to_entitlement_id', 'from_person_id', 'to_person_id', 'to_branch_id', 'days', 'sessions', 'reason', 'detail', 'created_by'];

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
    public function from(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class, 'from_entitlement_id')->withoutGlobalScope('branch');
    }

    /**
     * @return BelongsTo<Entitlement, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class, 'to_entitlement_id')->withoutGlobalScope('branch');
    }

    /** Le motif, et la précision s'il y en a une. */
    public function reasonText(): string
    {
        return $this->detail === null || $this->detail === '' ? $this->reason->label() : $this->reason->label().' · '.$this->detail;
    }

    protected function casts(): array
    {
        return [
            'reason' => TransferReason::class,
            'days' => 'integer',
            'sessions' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
