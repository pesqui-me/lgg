<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une dépense annulée dans les 15 minutes ; l'écriture inverse est au registre.
 *
 * @property int $id
 * @property int $expense_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
final class ExpenseCancellation extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'finance_expense_cancellations';

    protected $fillable = ['expense_id', 'created_by'];

    protected function casts(): array
    {
        return ['expense_id' => 'integer', 'created_by' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
