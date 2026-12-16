<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Le budget d'une catégorie de dépense, pour une salle et un mois. Facultatif ; il se change ou se
 * retire à tout moment (ce n'est pas une écriture d'argent).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $category_id
 * @property CarbonImmutable $month
 * @property int $amount_minor
 * @property string $currency
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Category|null $category
 */
final class Budget extends Model
{
    use BelongsToBranch;

    protected $table = 'finance_budgets';

    protected $fillable = ['branch_id', 'category_id', 'month', 'amount_minor', 'currency', 'created_by'];

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'category_id' => 'integer',
            'month' => 'immutable_date',
            'amount_minor' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
