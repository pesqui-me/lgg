<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\CategoryApproval;
use App\Modules\Finance\Enums\CategoryFlow;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une catégorie de dépense ou d'entrée, sur deux niveaux : un groupe (« Charges fixes ») et ses
 * catégories (« Loyer »). Celles de NOGYM ont une clé ; la direction en ajoute, renomme, archive ;
 * un gérant en propose, la direction les garde ou les range ailleurs.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $parent_id
 * @property CategoryFlow $flow
 * @property string|null $key
 * @property TranslatableText|null $name
 * @property int $position
 * @property string|null $ledger_account
 * @property CategoryApproval|null $approval
 * @property int|null $proposed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property-read Category|null $parent
 */
final class Category extends Model
{
    use HasUlids;

    protected $table = 'finance_categories';

    protected $fillable = ['parent_id', 'flow', 'key', 'name', 'position', 'ledger_account', 'approval', 'proposed_by', 'reviewed_at', 'archived_at', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function title(?string $locale = null): string
    {
        $name = $this->name?->in($locale) ?? '';
        if ($name !== '') {
            return $name;
        }

        return $this->key !== null ? (string) __('finance::finance.categories.'.$this->key, [], $locale) : '';
    }

    /** « Fonctionnement › Transport » ; un groupe seul : son nom. */
    public function path(?string $locale = null): string
    {
        return $this->parent !== null ? $this->parent->title($locale).' › '.$this->title($locale) : $this->title($locale);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** Proposée par un gérant et pas encore vue par la direction. */
    public function isPending(): bool
    {
        return $this->proposed_by !== null && $this->reviewed_at === null;
    }

    /**
     * @param  Builder<Category>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'flow' => CategoryFlow::class,
            'name' => TranslatableCast::class,
            'position' => 'integer',
            'approval' => CategoryApproval::class,
            'proposed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }
}
