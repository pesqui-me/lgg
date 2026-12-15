<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\ClosureReason;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une fermeture exceptionnelle de la salle : du premier au dernier jour fermé, inclus.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property ClosureReason $reason
 * @property string|null $detail
 * @property int|null $created_by
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BranchClosure extends Model
{
    use BelongsToBranch;
    use HasUlids;

    /** Au plus, d'une traite. */
    public const int MAX_DAYS = 31;

    protected $table = 'branch_closures';

    protected $fillable = ['branch_id', 'starts_on', 'ends_on', 'reason', 'detail', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return HasMany<BranchClosureRight, $this>
     */
    public function rights(): HasMany
    {
        return $this->hasMany(BranchClosureRight::class, 'closure_id')->withoutGlobalScope('branch');
    }

    /** Jours fermés, premier et dernier compris. */
    public function days(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    public function covers(CarbonImmutable $day): bool
    {
        return $day->betweenIncluded($this->starts_on, $this->ends_on);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    protected function casts(): array
    {
        return [
            'reason' => ClosureReason::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
