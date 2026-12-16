<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * La part d'une salle dans une dépense (pour ses budgets et sa vue d'ensemble).
 *
 * @property int $id
 * @property int $expense_id
 * @property int $branch_id
 * @property int $percent
 * @property int $amount_minor
 */
final class ExpenseShare extends Model
{
    public $timestamps = false;

    protected $table = 'finance_expense_shares';

    protected $fillable = ['expense_id', 'branch_id', 'percent', 'amount_minor'];

    protected function casts(): array
    {
        return ['expense_id' => 'integer', 'branch_id' => 'integer', 'percent' => 'integer', 'amount_minor' => 'integer'];
    }
}
