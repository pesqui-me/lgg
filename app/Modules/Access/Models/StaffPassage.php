<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Access\Enums\PassageKind;
use App\Support\Branches\BelongsToBranch;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une arrivée ou un départ d'une personne de l'équipe, badge passé au scan.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int $staff_id
 * @property PassageKind $kind In (arrivée) ou Out (départ)
 * @property EntrySource $source
 * @property int|null $point_id
 * @property int|null $created_by
 * @property CarbonImmutable $happened_at
 * @property-read AccessPoint|null $point
 */
final class StaffPassage extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public $timestamps = false;

    protected $table = 'access_staff_passages';

    protected $fillable = ['branch_id', 'staff_id', 'kind', 'source', 'point_id', 'created_by', 'happened_at'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<AccessPoint, $this>
     */
    public function point(): BelongsTo
    {
        return $this->belongsTo(AccessPoint::class, 'point_id')->withoutGlobalScope('branch');
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'staff_id' => 'integer',
            'kind' => PassageKind::class,
            'source' => EntrySource::class,
            'point_id' => 'integer',
            'created_by' => 'integer',
            'happened_at' => 'immutable_datetime',
        ];
    }
}
