<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Partenaire de l'organisation (ministère, entreprise, école…) : ses membres portent un badge.
 *
 * @property int $id
 * @property string $public_id
 * @property TranslatableText $name
 * @property string $badge
 * @property string $color
 * @property bool $asks_reference
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Convention extends Model
{
    use HasUlids;

    protected $table = 'client_conventions';

    protected $fillable = ['name', 'badge', 'color', 'asks_reference', 'archived_at', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return HasMany<Person, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(Person::class, 'convention_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => TranslatableCast::class,
            'asks_reference' => 'boolean',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
