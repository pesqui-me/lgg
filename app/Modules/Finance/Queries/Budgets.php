<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Les budgets du mois et ce qui a été dépensé en face, salle par salle (la part de chaque salle d'une
 * dépense répartie). Une catégorie de premier niveau compte aussi ce qui est dépensé dans ses
 * sous-catégories. Calculé, jamais stocké.
 */
final readonly class Budgets
{
    /**
     * Dépensé ce mois, par salle puis par catégorie (sous-catégories remontées dans leur parent).
     * $until arrête le compte à ce jour-là (pour comparer « du 1er au 16 »).
     *
     * @param  list<int>  $branchIds
     * @return array<int, array<int, int>>
     */
    public function spent(array $branchIds, CarbonImmutable $month, ?CarbonImmutable $until = null): array
    {
        $from = $month->startOfMonth()->toDateString();
        $to = $until !== null && $until->lessThan($month->endOfMonth()) ? $until->toDateString() : $month->endOfMonth()->toDateString();
        $rows = DB::table('finance_expense_shares as s')
            ->join('finance_expenses as e', 'e.id', '=', 's.expense_id')
            ->leftJoin('finance_expense_cancellations as c', 'c.expense_id', '=', 'e.id')
            ->whereNull('c.id')
            ->where('e.kind', ExpenseKind::Expense->value)
            ->whereNotNull('e.category_id')
            ->whereIn('s.branch_id', $branchIds)
            ->whereBetween('e.occurred_on', [$from, $to])
            ->groupBy('s.branch_id', 'e.category_id')
            ->selectRaw('s.branch_id as branch_id, e.category_id as category_id, SUM(s.amount_minor) as total')
            ->get();
        $parents = Category::query()->whereNotNull('parent_id')->pluck('parent_id', 'id')->map(fn ($p): int => (int) $p)->all();
        $out = [];
        foreach ($rows as $row) {
            $branch = (int) $row->branch_id;
            $category = (int) $row->category_id;
            $total = (int) $row->total;
            $out[$branch][$category] = ($out[$branch][$category] ?? 0) + $total;
            if (isset($parents[$category])) {
                $out[$branch][$parents[$category]] = ($out[$branch][$parents[$category]] ?? 0) + $total;
            }
        }

        return $out;
    }

    /**
     * Les budgets de ces salles pour ce mois.
     *
     * @param  list<int>  $branchIds
     * @return Collection<int, Budget>
     */
    public function of(array $branchIds, CarbonImmutable $month): Collection
    {
        return Budget::query()->withoutGlobalScope('branch')->with('category.parent')
            ->whereIn('branch_id', $branchIds)->whereDate('month', $month->startOfMonth()->toDateString())->get();
    }

    /**
     * Les catégories de dépense proposées pour un budget, rangées comme à l'écran des dépenses.
     *
     * @return Collection<int, Category>
     */
    public function categories(): Collection
    {
        return Category::query()->open()->with('parent')->where('flow', CategoryFlow::Out)->orderBy('position')->get();
    }

    /** Le pourcentage dépensé, arrondi vers le bas (un budget à 0 est atteint dès le premier franc). */
    public static function percent(int $spent, int $budget): int
    {
        if ($budget <= 0) {
            return $spent > 0 ? 100 : 0;
        }

        return intdiv($spent * 100, $budget);
    }
}
