<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\BlockReason;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Un blocage d'accès : en cours tant qu'il n'est pas levé. Il vaut dans toutes les succursales ;
 * le scope de succursale ne sert qu'aux listes de la succursale qui l'a posé.
 *
 * @property int $id
 * @property string $public_id
 * @property int $person_id
 * @property int $branch_id
 * @property BlockReason $reason
 * @property int|null $blocked_by
 * @property CarbonImmutable|null $lifted_at
 * @property int|null $lifted_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class AccessBlock extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'access_blocks';

    protected $fillable = ['person_id', 'branch_id', 'reason', 'blocked_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function isActive(): bool
    {
        return $this->lifted_at === null;
    }

    /**
     * Le blocage en cours d'un client, où qu'il ait été posé.
     */
    public static function activeFor(int $personId): ?self
    {
        return self::query()->withoutGlobalScope('branch')->where('person_id', $personId)->whereNull('lifted_at')->latest('id')->first();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('lifted_at');
    }

    protected function casts(): array
    {
        return [
            'reason' => BlockReason::class,
            'lifted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
