<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Modules\Clients\Enums\NoteAudience;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une note de l'équipe sur un client. Épinglée, ou rappel arrivé à sa date, c'est une note « à
 * savoir » : en tête de fiche, au scan et à la caisse. Son public dit qui la lit.
 *
 * @property int $id
 * @property string $public_id
 * @property int $person_id
 * @property string $body
 * @property CarbonImmutable|null $pinned_at
 * @property NoteAudience $audience
 * @property CarbonImmutable|null $remind_on
 * @property CarbonImmutable|null $done_at
 * @property int|null $done_by
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class ClientNote extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $table = 'client_notes';

    protected $fillable = ['person_id', 'body', 'pinned_at', 'audience', 'remind_on', 'created_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['audience' => 'team'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function isPinned(): bool
    {
        return $this->pinned_at !== null;
    }

    public function isReminder(): bool
    {
        return $this->remind_on !== null;
    }

    /** Un rappel arrivé à sa date et pas encore fait. */
    public function isDue(CarbonImmutable $today): bool
    {
        return $this->remind_on !== null && $this->done_at === null && $this->remind_on->lte($today);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePinned(Builder $query): Builder
    {
        return $query->whereNotNull('pinned_at');
    }

    /**
     * Les notes « à savoir » ce jour-là : épinglées, ou rappels arrivés à leur date et pas faits.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeToKnow(Builder $query, CarbonImmutable $today): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNotNull('pinned_at')
            ->orWhere(fn (Builder $r) => $r->whereNull('done_at')->whereDate('remind_on', '<=', $today->toDateString())));
    }

    /**
     * Les notes qu'une personne peut lire : celles de ses publics, et les siennes.
     *
     * @param  Builder<self>  $query
     * @param  list<NoteAudience>  $audiences
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, array $audiences, ?int $staffId): Builder
    {
        $values = array_map(fn (NoteAudience $a): string => $a->value, $audiences);

        return $query->where(fn (Builder $q) => $q->whereIn('audience', $values)
            ->when($staffId, fn (Builder $mine, int $id) => $mine->orWhere('created_by', $id)));
    }

    protected function casts(): array
    {
        return [
            'pinned_at' => 'immutable_datetime',
            'audience' => NoteAudience::class,
            'remind_on' => 'immutable_date',
            'done_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
