<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Events\BudgetReached;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Queries\Budgets;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Après une dépense : les budgets touchés (sa catégorie et la catégorie du dessus, dans chaque salle de
 * sa répartition) qui viennent d'atteindre le seuil de la salle ou d'être dépassés préviennent, une fois
 * par seuil et par budget.
 */
final readonly class BudgetWatch
{
    public function __construct(private Budgets $budgets, private FinanceRules $rules, private Branches $branches) {}

    public function after(Expense $expense): int
    {
        if ($expense->kind !== ExpenseKind::Expense || $expense->category_id === null) {
            return 0;
        }
        $category = Category::query()->find($expense->category_id);
        $categories = array_values(array_filter([$expense->category_id, $category?->parent_id]));
        $branchIds = array_values(array_map(intval(...), $expense->shares()->pluck('branch_id')->all()));
        $month = $expense->occurred_on->startOfMonth();
        $budgets = Budget::query()->withoutGlobalScope('branch')->with('category')
            ->whereIn('branch_id', $branchIds)->whereIn('category_id', $categories)->whereDate('month', $month->toDateString())->get();
        if ($budgets->isEmpty()) {
            return 0;
        }
        $spent = $this->budgets->spent($branchIds, $month);
        $names = $this->branches->names($branchIds);
        $locale = (string) config('app.locale');
        $sent = 0;
        foreach ($budgets as $budget) {
            $used = $spent[$budget->branch_id][$budget->category_id] ?? 0;
            $percent = Budgets::percent($used, $budget->amount_minor);
            $warn = $this->rules->budgetWarn($budget->branch_id);
            $levels = array_filter([
                $warn > 0 && $percent >= $warn ? $warn : null,
                $used > $budget->amount_minor ? 100 : null,
            ]);
            $new = [];
            foreach ($levels as $level) {
                if (DB::table('finance_budget_alerts')->insertOrIgnore(['budget_id' => $budget->id, 'level' => $level, 'created_at' => now()]) === 1) {
                    $new[] = $level;
                }
            }
            if ($new === []) {
                continue;
            }
            BudgetReached::dispatch(
                in_array(100, $new, true),
                $budget->branch_id,
                trim(($budget->category?->title($locale) ?? '').' · '.($names[$budget->branch_id] ?? ''), ' ·'),
                $percent,
                Money::of($used, $budget->currency)->format($locale),
                $budget->amount()->format($locale),
                $used,
                route('finance.budgets', [], false),
            );
            $sent++;
        }

        return $sent;
    }
}
