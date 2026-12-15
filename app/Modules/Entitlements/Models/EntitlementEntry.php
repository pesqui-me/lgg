<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une entrée en salle et le droit qui l'a permise. Pour un carnet, elle compte une séance tant
 * qu'elle n'est pas annulée.
 *
 * @property int $id
 * @property string $public_id
 * @property int $person_id
 * @property int $branch_id
 * @property int $entitlement_id
 * @property bool $counted
 * @property EntrySource $source
 * @property CarbonImmutable $entered_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $undone_at
 * @property int|null $undone_by
 * @property string|null $undo_reason
 * @property-read Entitlement $entitlement
 */
final class EntitlementEntry extends Model
{
    use BelongsToBranch;
    use HasUlids;

    /** Pendant ce délai, l'accueil annule seul une entrée comptée par erreur. */
    public const int UNDO_MINUTES = 15;

    protected $table = 'entitlement_entries';

    protected $fillable = ['person_id', 'branch_id', 'entitlement_id', 'counted', 'source', 'entered_at', 'created_by'];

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

    /** Dernier instant où l'accueil peut encore l'annuler seul. */
    public function undoUntil(): CarbonImmutable
    {
        return $this->entered_at->addMinutes(self::UNDO_MINUTES);
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'counted' => 'boolean',
            'source' => EntrySource::class,
            'entered_at' => 'immutable_datetime',
            'undone_at' => 'immutable_datetime',
        ];
    }
}
