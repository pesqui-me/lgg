<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\ApprovalLevel;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Une dépense demandée avant de payer. Rien ne sort du compte tant qu'elle n'est pas accordée ; une fois
 * accordée, celui qui l'a demandée la paie (elle devient alors une dépense). Ajout seul : l'état se lit
 * dans la réponse et dans la dépense qui la paie.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int|null $account_id
 * @property int $category_id
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $payee
 * @property string $label
 * @property string|null $note
 * @property string|null $photo_path
 * @property array<int|string, int>|null $shares
 * @property ApprovalLevel $level
 * @property int|null $created_by
 * @property int|null $recurring_id
 * @property CarbonImmutable|null $recurring_month
 * @property CarbonImmutable $created_at
 * @property-read Account|null $account
 * @property-read Category|null $category
 * @property-read Approval|null $approval
 * @property-read Expense|null $expense
 */
final class ExpenseRequest extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'finance_expense_requests';

    protected $fillable = ['branch_id', 'account_id', 'category_id', 'amount_minor', 'currency', 'payee', 'label', 'note', 'photo_path', 'shares', 'level', 'created_by', 'recurring_id', 'recurring_month'];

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
     * @return BelongsTo<Recurring, $this>
     */
    public function recurring(): BelongsTo
    {
        return $this->belongsTo(Recurring::class)->withoutGlobalScope('branch');
    }

    /**
     * @return HasOne<Approval, $this>
     */
    public function approval(): HasOne
    {
        return $this->hasOne(Approval::class, 'subject_id')->where('subject_type', Approval::REQUEST);
    }

    /**
     * @return HasOne<Expense, $this>
     */
    public function expense(): HasOne
    {
        return $this->hasOne(Expense::class, 'request_id')->withoutGlobalScope('branch');
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    /** pending, granted (à payer), paid, refused, withdrawn. */
    public function state(): string
    {
        return match (true) {
            $this->approval === null => 'pending',
            $this->approval->decision === Approval::NO => 'refused',
            $this->approval->decision === Approval::WITHDRAWN => 'withdrawn',
            $this->expense !== null => 'paid',
            default => 'granted',
        };
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Une demande ne se modifie pas : elle se retire.'));
        self::deleting(fn (): never => throw new LogicException('Une demande ne s\'efface pas.'));
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'account_id' => 'integer',
            'category_id' => 'integer',
            'amount_minor' => 'integer',
            'shares' => 'array',
            'level' => ApprovalLevel::class,
            'created_by' => 'integer',
            'recurring_id' => 'integer',
            'recurring_month' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }
}
