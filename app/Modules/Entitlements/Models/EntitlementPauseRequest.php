<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\PauseReason;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une pause demandée par le client depuis son téléphone, en attente de l'accueil, puis acceptée
 * (avec la pause créée) ou refusée (avec le motif), ou retirée par le client.
 *
 * @property int $id
 * @property string $public_id
 * @property int $entitlement_id
 * @property int $person_id
 * @property int $branch_id
 * @property CarbonImmutable $starts_on
 * @property int $days
 * @property PauseReason|null $reason_code
 * @property CarbonImmutable|null $decided_at
 * @property int|null $decided_by
 * @property bool|null $accepted
 * @property string|null $refusal
 * @property int|null $pause_id
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable $created_at
 * @property-read Entitlement $entitlement
 */
final class EntitlementPauseRequest extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'entitlement_pause_requests';

    protected $fillable = ['entitlement_id', 'person_id', 'branch_id', 'starts_on', 'days', 'reason_code'];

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

    public function isPending(): bool
    {
        return $this->decided_at === null && $this->withdrawn_at === null;
    }

    /** Le dernier jour demandé. */
    public function endsOn(): CarbonImmutable
    {
        return $this->starts_on->addDays($this->days - 1);
    }

    /**
     * Les demandes qui attendent une réponse.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('decided_at')->whereNull('withdrawn_at');
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'days' => 'integer',
            'reason_code' => PauseReason::class,
            'decided_at' => 'immutable_datetime',
            'accepted' => 'boolean',
            'withdrawn_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
