<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une dépense qui revient : loyer, électricité, internet, salaires. Rien ne part tout seul : chaque
 * échéance attend qu'on la paie (une vraie dépense) ou qu'on la saute.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int|null $account_id
 * @property int $category_id
 * @property string $label
 * @property string|null $payee
 * @property int $amount_minor
 * @property string $currency
 * @property bool $variable
 * @property int $every_months
 * @property int $day
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property array<int|string, int>|null $shares
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property-read Account|null $account
 * @property-read Category|null $category
 */
final class Recurring extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const array EVERY = [1, 2, 3, 6, 12];

    /** Le jour « 31 » veut dire : le dernier jour du mois. */
    public const int LAST_DAY = 31;

    protected $table = 'finance_recurrings';

    protected $fillable = ['branch_id', 'account_id', 'category_id', 'label', 'payee', 'amount_minor', 'currency', 'variable', 'every_months', 'day', 'starts_on', 'ends_on', 'shares', 'archived_at', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<RecurringSkip, $this>
     */
    public function skips(): HasMany
    {
        return $this->hasMany(RecurringSkip::class);
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    /** Ce mois (le 1er) a-t-il une échéance ? */
    public function dueIn(CarbonImmutable $month): bool
    {
        // Comparé en numéro de mois : le fuseau du mois demandé ne compte pas.
        $at = $month->year * 12 + $month->month;
        $start = $this->starts_on->year * 12 + $this->starts_on->month;
        if ($at < $start || ($this->ends_on !== null && $at > $this->ends_on->year * 12 + $this->ends_on->month)) {
            return false;
        }

        return ($at - $start) % max(1, $this->every_months) === 0;
    }

    /** Le jour de l'échéance de ce mois (le dernier jour si le mois est plus court). */
    public function dueDate(CarbonImmutable $month): CarbonImmutable
    {
        $month = $month->startOfMonth();

        return $month->setDay(min($this->day, $month->daysInMonth));
    }

    /** La prochaine échéance à partir de ce mois (compris), ou null si elle est finie. */
    public function nextFrom(CarbonImmutable $month): ?CarbonImmutable
    {
        $m = $month->startOfMonth();
        for ($i = 0; $i < 24; $i++) {
            if ($this->ends_on !== null && $m->greaterThan($this->ends_on->startOfMonth())) {
                return null;
            }
            if ($this->dueIn($m)) {
                return $m;
            }
            $m = $m->addMonth();
        }

        return null;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<Recurring>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'account_id' => 'integer',
            'category_id' => 'integer',
            'amount_minor' => 'integer',
            'variable' => 'boolean',
            'every_months' => 'integer',
            'day' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'shares' => 'array',
            'archived_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }
}
