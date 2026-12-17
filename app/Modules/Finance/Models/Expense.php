<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Une dépense, une autre entrée, un apport ou un prélèvement. Le montant, le compte et la date ne
 * changent plus : on annule (15 minutes) ou on corrige par l'écriture inverse. Seul le justificatif
 * peut s'ajouter après coup.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property ExpenseKind $kind
 * @property int|null $account_id
 * @property int|null $category_id
 * @property int $amount_minor
 * @property string $currency
 * @property CarbonImmutable $occurred_on
 * @property string|null $payee
 * @property string $label
 * @property string|null $note
 * @property string|null $photo_path
 * @property string|null $source_type
 * @property string|null $source_ref
 * @property ApprovalLevel|null $approval_level
 * @property int|null $request_id
 * @property int|null $recurring_id
 * @property CarbonImmutable|null $recurring_month
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $photo_added_at
 * @property-read Account|null $account
 * @property-read Category|null $category
 * @property-read Collection<int, ExpenseShare> $shares
 * @property-read ExpenseCancellation|null $cancellation
 */
final class Expense extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    /** Ce qui peut changer après coup : le justificatif. */
    private const array MUTABLE = ['photo_path', 'photo_added_at'];

    protected $table = 'finance_expenses';

    protected $fillable = ['branch_id', 'kind', 'account_id', 'category_id', 'amount_minor', 'currency', 'occurred_on', 'payee', 'label', 'note', 'photo_path', 'source_type', 'source_ref', 'approval_level', 'request_id', 'created_by', 'photo_added_at', 'recurring_id', 'recurring_month'];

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
     * @return HasMany<ExpenseShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(ExpenseShare::class);
    }

    /**
     * @return HasOne<ExpenseCancellation, $this>
     */
    public function cancellation(): HasOne
    {
        return $this->hasOne(ExpenseCancellation::class);
    }

    /**
     * La correction qui l'a remplacée, s'il y en a une.
     *
     * @return HasOne<ExpenseCorrection, $this>
     */
    public function correction(): HasOne
    {
        return $this->hasOne(ExpenseCorrection::class, 'expense_id');
    }

    /**
     * La correction dont elle est la bonne version, s'il y en a une.
     *
     * @return HasOne<ExpenseCorrection, $this>
     */
    public function corrects(): HasOne
    {
        return $this->hasOne(ExpenseCorrection::class, 'replacement_id');
    }

    /**
     * @return HasOne<Approval, $this>
     */
    public function approval(): HasOne
    {
        return $this->hasOne(Approval::class, 'subject_id')->where('subject_type', Approval::EXPENSE);
    }

    /**
     * @return BelongsTo<ExpenseRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ExpenseRequest::class, 'request_id')->withoutGlobalScope('branch');
    }

    /** Payée, en attente qu'on la valide. */
    public function awaitsApproval(): bool
    {
        return $this->approval_level !== null && $this->approval === null && ! $this->isCancelled();
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    public function isCancelled(): bool
    {
        return $this->cancellation !== null;
    }

    /** Une sortie de caisse reprise : payée avec le tiroir, pas avec un compte. */
    public function fromDrawer(): bool
    {
        return $this->source_type === 'cash_out';
    }

    protected static function booted(): void
    {
        self::updating(function (Expense $expense): void {
            if (array_diff(array_keys($expense->getDirty()), self::MUTABLE) !== []) {
                throw new LogicException('Une dépense ne se modifie pas : elle s\'annule ou se corrige.');
            }
        });
        self::deleting(fn (): never => throw new LogicException('Une dépense ne s\'efface pas.'));
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'kind' => ExpenseKind::class,
            'approval_level' => ApprovalLevel::class,
            'request_id' => 'integer',
            'account_id' => 'integer',
            'category_id' => 'integer',
            'amount_minor' => 'integer',
            'occurred_on' => 'immutable_date',
            'created_by' => 'integer',
            'recurring_id' => 'integer',
            'recurring_month' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'photo_added_at' => 'immutable_datetime',
        ];
    }
}
