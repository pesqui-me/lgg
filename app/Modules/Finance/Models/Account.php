<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un compte de trésorerie : coffre d'une salle, numéro Mobile Money, banque, service en ligne. Il
 * appartient à une salle ou il est commun (branch_id null), d'où l'absence de BelongsToBranch : la
 * visibilité se filtre avec visibleIn(). Son solde est la somme de ses lignes du registre.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $branch_id
 * @property AccountKind $kind
 * @property AccountProvider|null $provider
 * @property TranslatableText|null $name
 * @property string|null $detail
 * @property string $currency
 * @property bool $managers_see
 * @property bool $unsorted
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Account extends Model
{
    use HasUlids;

    protected $table = 'finance_accounts';

    protected $fillable = ['branch_id', 'kind', 'provider', 'name', 'detail', 'currency', 'managers_see', 'unsorted', 'archived_at', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /** Le nom affiché : « MTN MoMo · 97 00 00 01 », « Coffre », « À ranger ». */
    public function title(): string
    {
        if ($this->unsorted) {
            return __('finance::finance.unsorted.name');
        }
        $name = $this->name?->in() ?? '';
        if ($name === '') {
            $name = $this->provider?->label() ?? $this->kind->label();
        }

        return $this->detail !== null && $this->detail !== '' ? $name.' · '.$this->detail : $name;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Les comptes qu'on voit depuis une salle : les siens, et les comptes communs ouverts aux gérants
     * (ou tous les communs pour la direction). Salle null : tous les comptes.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleIn(Builder $query, ?int $branchId, bool $direction): void
    {
        if ($branchId === null) {
            return;
        }
        $query->where(function (Builder $q) use ($branchId, $direction): void {
            $q->where('branch_id', $branchId)->orWhere(function (Builder $common) use ($direction): void {
                $common->whereNull('branch_id');
                if (! $direction) {
                    $common->where('managers_see', true);
                }
            });
        });
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'kind' => AccountKind::class,
            'provider' => AccountProvider::class,
            'name' => TranslatableCast::class,
            'managers_see' => 'boolean',
            'unsorted' => 'boolean',
            'archived_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }
}
