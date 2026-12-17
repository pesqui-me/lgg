<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Les chiffres de la vue d'ensemble : ce qui est entré et sorti sur une période, et les sorties par
 * catégorie. « Entré » : les encaissements (caisse, en ligne, moins les remboursements) et les entrées
 * hors vente ; « Sorti » : les dépenses, sorties de caisse comprises. Les virements entre comptes, les
 * apports et prélèvements du propriétaire n'y sont pas : ils ne sont ni gagnés ni dépensés.
 */
final readonly class Overview
{
    private const array SALES = [EntryKind::Sale, EntryKind::Refund, EntryKind::Online];

    public function __construct(private Budgets $budgets) {}

    /**
     * @param  list<int>  $branchIds
     * @return array{in: int, out: int}
     */
    public function flows(array $branchIds, string $currency, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sales = (int) DB::table('ledger_entries')
            ->whereIn('kind', array_map(fn (EntryKind $k): string => $k->value, self::SALES))
            ->whereIn('branch_id', $branchIds)->where('currency', $currency)
            ->whereBetween('occurred_at', [$from->utc(), $to->utc()])
            ->sum('amount_minor');
        $days = [$from->toDateString(), $to->toDateString()];
        $shares = fn (ExpenseKind $kind): int => (int) DB::table('finance_expense_shares as s')
            ->join('finance_expenses as e', 'e.id', '=', 's.expense_id')
            ->leftJoin('finance_expense_cancellations as c', 'c.expense_id', '=', 'e.id')
            ->whereNull('c.id')
            ->where('e.kind', $kind->value)->where('e.currency', $currency)
            ->whereIn('s.branch_id', $branchIds)
            ->whereBetween('e.occurred_on', $days)
            ->sum('s.amount_minor');

        return ['in' => $sales + $shares(ExpenseKind::Income), 'out' => $shares(ExpenseKind::Expense)];
    }

    /**
     * Les sorties du mois (jusqu'à $until) par catégorie, avec la même période du mois d'avant, de la
     * plus grosse à la plus petite. Une dépense notée sur un groupe compte sous le nom du groupe.
     *
     * @param  list<int>  $branchIds
     * @return list<array{category: Category, amount: int, previous: int}>
     */
    public function byCategory(array $branchIds, CarbonImmutable $month, CarbonImmutable $until): array
    {
        $now = $this->sum($this->budgets->spent($branchIds, $month, $until));
        $prevMonth = $month->subMonthNoOverflow();
        $prevUntil = $prevMonth->setDay(min($until->day, $prevMonth->daysInMonth));
        $before = $this->sum($this->budgets->spent($branchIds, $prevMonth, $prevUntil));

        $ids = array_keys($now + $before);
        $categories = Category::query()->whereIn('id', $ids)->get()->keyBy('id');
        $children = Category::query()->whereIn('parent_id', $ids)->pluck('parent_id', 'id')->map(fn ($p): int => (int) $p)->all();
        $rows = [];
        foreach ($categories as $id => $category) {
            $amount = $now[$id] ?? 0;
            $previous = $before[$id] ?? 0;
            if ($category->parent_id === null) {
                // Un groupe : seulement ce qui est noté directement dessus (ses catégories ont leur ligne).
                foreach ($children as $child => $parent) {
                    if ($parent === $id) {
                        $amount -= $now[$child] ?? 0;
                        $previous -= $before[$child] ?? 0;
                    }
                }
            }
            if ($amount <= 0 && $previous <= 0) {
                continue;
            }
            $rows[] = ['category' => $category, 'amount' => max(0, $amount), 'previous' => max(0, $previous)];
        }
        usort($rows, fn (array $a, array $b): int => [$b['amount'], $b['previous']] <=> [$a['amount'], $a['previous']]);

        return $rows;
    }

    /**
     * Additionne les salles : catégorie => total.
     *
     * @param  array<int, array<int, int>>  $spent
     * @return array<int, int>
     */
    private function sum(array $spent): array
    {
        $out = [];
        foreach ($spent as $byCategory) {
            foreach ($byCategory as $category => $total) {
                $out[$category] = ($out[$category] ?? 0) + $total;
            }
        }

        return $out;
    }

    /** L'évolution en %, arrondie ; null quand il n'y a rien à comparer. */
    public static function change(int $now, int $before): ?int
    {
        if ($before <= 0) {
            return null;
        }

        return (int) round(($now - $before) * 100 / $before);
    }
}
