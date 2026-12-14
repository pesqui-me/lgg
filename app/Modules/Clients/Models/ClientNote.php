<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une note de l'équipe sur un client. Épinglée, c'est une note « à savoir » montrée en tête de fiche.
 *
 * @property int $id
 * @property string $public_id
 * @property int $person_id
 * @property string $body
 * @property CarbonImmutable|null $pinned_at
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

    protected $fillable = ['person_id', 'body', 'pinned_at', 'created_by'];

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

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePinned(Builder $query): Builder
    {
        return $query->whereNotNull('pinned_at');
    }

    protected function casts(): array
    {
        return [
            'pinned_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
