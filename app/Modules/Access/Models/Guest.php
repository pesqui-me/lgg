<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un invité entré avec un membre. Annulé (cancelled_at) il ne compte plus dans les invités du mois.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int $member_id
 * @property int $guest_id
 * @property int|null $passage_id
 * @property int|null $created_by
 * @property CarbonImmutable $happened_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property-read Passage|null $passage
 */
final class Guest extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public $timestamps = false;

    protected $table = 'access_guests';

    protected $fillable = ['branch_id', 'member_id', 'guest_id', 'passage_id', 'created_by', 'happened_at'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Passage, $this>
     */
    public function passage(): BelongsTo
    {
        return $this->belongsTo(Passage::class)->withoutGlobalScope('branch');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'member_id' => 'integer',
            'guest_id' => 'integer',
            'passage_id' => 'integer',
            'created_by' => 'integer',
            'cancelled_by' => 'integer',
            'happened_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
