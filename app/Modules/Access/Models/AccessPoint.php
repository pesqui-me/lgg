<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Access\Enums\PointDirection;
use App\Modules\Access\Enums\PointKind;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Un point d'accès d'une salle : une borne (tablette appairée par un code) ou un tourniquet.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property string $name
 * @property PointKind $kind
 * @property PointDirection $direction
 * @property string|null $device_hash
 * @property string|null $pairing_code
 * @property CarbonImmutable|null $pairing_expires_at
 * @property CarbonImmutable|null $paired_at
 * @property CarbonImmutable|null $last_seen_at
 * @property CarbonImmutable|null $disabled_at
 * @property int|null $created_by
 */
final class AccessPoint extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'access_points';

    protected $fillable = ['branch_id', 'name', 'kind', 'direction', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function isActive(): bool
    {
        return $this->disabled_at === null;
    }

    public function isPaired(): bool
    {
        return $this->device_hash !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PointKind::class,
            'direction' => PointDirection::class,
            'pairing_expires_at' => 'immutable_datetime',
            'paired_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
        ];
    }
}
