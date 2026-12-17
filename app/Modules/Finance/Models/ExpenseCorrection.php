<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une dépense corrigée : elle est annulée (écriture inverse) et la bonne est notée à sa place.
 *
 * @property int $id
 * @property int $expense_id
 * @property int $replacement_id
 * @property string $reason
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Expense|null $replacement
 * @property-read Expense|null $expense
 */
final class ExpenseCorrection extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'finance_expense_corrections';

    protected $fillable = ['expense_id', 'replacement_id', 'reason', 'created_by'];

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function replacement(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'replacement_id')->withoutGlobalScope('branch');
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id')->withoutGlobalScope('branch');
    }

    protected function casts(): array
    {
        return ['expense_id' => 'integer', 'replacement_id' => 'integer', 'created_by' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
