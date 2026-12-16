<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Budget;
use App\Modules\Organization\Contracts\Branches;

/**
 * Reprend les budgets d'un mois sur un autre, pour une salle : seules les catégories sans budget dans
 * le mois visé sont ajoutées, rien n'est écrasé. Renvoie le nombre de budgets ajoutés.
 */
final readonly class CopyBudgets
{
    public function __construct(private Branches $branches) {}

    public function handle(int $branchId, string $from, string $to, ?int $by = null): int
    {
        if (! $this->branches->exists($branchId)) {
            throw FinanceRefused::because('branch', 'branch');
        }
        $source = SetBudget::month($from);
        $target = SetBudget::month($to);
        if ($source->equalTo($target)) {
            throw FinanceRefused::because('budget_month', 'month');
        }
        $query = fn () => Budget::query()->withoutGlobalScope('branch')->where('branch_id', $branchId);
        $taken = $query()->whereDate('month', $target->toDateString())->pluck('category_id')->all();
        $added = 0;
        foreach ($query()->with('category')->whereDate('month', $source->toDateString())->whereNotIn('category_id', $taken)->get() as $budget) {
            if ($budget->category === null || $budget->category->isArchived()) {
                continue;
            }
            Budget::query()->create([
                'branch_id' => $branchId,
                'category_id' => $budget->category_id,
                'month' => $target->toDateString(),
                'amount_minor' => $budget->amount_minor,
                'currency' => $budget->currency,
                'created_by' => $by,
            ]);
            $added++;
        }
        if ($added === 0) {
            throw FinanceRefused::because('budget_nothing');
        }

        return $added;
    }
}
