<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Data\Bill;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\SafeCount;
use App\Modules\Finance\Models\Statement;
use App\Modules\Finance\Models\Transfer;
use App\Modules\Finance\Queries\AccountBoard;
use App\Modules\Finance\Queries\Bills;
use App\Modules\Finance\Queries\Budgets;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Finance\Queries\HeldCash;
use App\Modules\Finance\Queries\Overview;
use App\Modules\Finance\Queries\Transfers;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Trésorerie › Vue d'ensemble : où est l'argent, ce qui est entré et sorti ce mois-ci, ce qui attend
 * (à accorder, à payer, budgets), les sorties par catégorie et l'export pour le comptable. Pour la
 * direction (toutes les salles ou une) et le gérant (sa salle et les comptes communs qu'il voit).
 * Au téléphone, les mêmes blocs se rangent l'un sous l'autre.
 */
#[Layout('layouts::admin')]
final class OverviewPage extends Component
{
    /** Les échéances montrées : en retard, et celles des 7 prochains jours. */
    public const int BILL_DAYS = 7;

    public function mount(): void
    {
        abort_unless(Gate::allows('finance.view'), 403);
    }

    public function render(
        AccountBoard $board, BranchContext $context, Branches $branches, Settings $settings, Transfers $transfers,
        HeldCash $held, Overview $overview, Bills $bills, Budgets $budgets, FinanceRules $rules,
    ): View {
        $direction = Gate::allows('finance.configure');
        $branchId = $context->id();
        $ids = $branchId !== null ? [$branchId] : $branches->activeIds();
        $currency = (string) $settings->get('organization.currency');
        $tz = (string) $settings->get('organization.timezone');
        $now = CarbonImmutable::now($tz);
        $zone = fn (?int $id): string => ($id !== null ? $branches->timezone($id) : null) ?? $tz;

        // Où est l'argent.
        $groups = $board->groups($branchId, $direction);
        $total = Money::zero($currency);
        $accounts = [];
        foreach ($groups as $g) {
            foreach ($g['accounts'] as $row) {
                $accounts[] = $row['account'];
                if ($row['balance']->currency->code === $currency) {
                    $total = $total->plus($row['balance']);
                }
            }
        }
        $accountIds = array_map(fn (Account $a): int => $a->id, $accounts);
        $transit = $transfers->inTransit($accountIds);
        $transitTotal = (int) $transit->filter(fn (Transfer $t): bool => $t->currency === $currency)->sum('amount_minor');
        $notes = $this->notes($accounts, $held, $transit, $zone, $now);
        $hands = [];
        foreach ($groups as $g) {
            foreach ($g['accounts'] as $row) {
                if ($row['account']->kind === AccountKind::Hand && $row['balance']->isPositive()) {
                    $hands[] = $row + ['days' => $held->days($row['account'], $zone($row['account']->branch_id), $now)];
                }
            }
        }

        // Ce mois-ci, comparé à la même période du mois d'avant.
        $month = CarbonImmutable::create($now->year, $now->month, 1, 0, 0, 0, $tz) ?? $now->startOfMonth();
        $flows = $overview->flows($ids, $currency, $month, $now);
        $prevStart = $month->subMonthNoOverflow();
        $prevEnd = $prevStart->setDay(min($now->day, $prevStart->daysInMonth))->setTime($now->hour, $now->minute, $now->second);
        $before = $overview->flows($ids, $currency, $prevStart, $prevEnd);
        $budgetMonth = CarbonImmutable::create($now->year, $now->month, 1) ?? $month;
        $categories = $overview->byCategory($ids, $budgetMonth, CarbonImmutable::create($now->year, $now->month, $now->day) ?? $budgetMonth);

        // Ce qui attend.
        $limit = $now->startOfDay()->addDays(self::BILL_DAYS);
        $due = $bills->month($budgetMonth)->merge($bills->month($budgetMonth->addMonth()))
            ->filter(fn (Bill $b): bool => $b->open() && $b->due->lessThanOrEqualTo($limit->toDateString()))
            ->sortBy(fn (Bill $b): string => $b->due->toDateString())->values();
        $spent = $budgets->spent($ids, $budgetMonth);
        $watch = $budgets->of($ids, $budgetMonth)
            ->map(function (Budget $b) use ($spent, $rules): array {
                $used = $spent[$b->branch_id][$b->category_id] ?? 0;

                return ['budget' => $b, 'spent' => $used, 'pct' => Budgets::percent($used, $b->amount_minor), 'warn' => $rules->budgetWarn($b->branch_id)];
            })
            ->filter(fn (array $r): bool => $r['spent'] > $r['budget']->amount_minor || ($r['warn'] > 0 && $r['pct'] >= $r['warn']))
            ->sortByDesc('pct')->values();

        return view('finance::livewire.overview', [
            'groups' => $groups,
            'total' => $total,
            'transitTotal' => Money::of($transitTotal, $currency),
            'hands' => $hands,
            'notes' => $notes,
            'flows' => $flows,
            'before' => $before,
            'categories' => $categories,
            'bills' => $due,
            'watch' => $watch,
            'branchNames' => $branches->names(),
            'branchName' => $branchId !== null ? ($branches->names([$branchId])[$branchId] ?? '') : null,
            'currency' => $currency,
            'now' => $now,
            'monthStart' => $month,
            'locale' => app()->getLocale(),
            'direction' => $direction,
        ]);
    }

    /**
     * Une petite phrase sous chaque compte : gardé depuis, dernier comptage, dernier relevé, en route.
     *
     * @param  list<Account>  $accounts
     * @param  iterable<Transfer>  $transit
     * @param  callable(?int): string  $zone
     * @return array<int, array{text: string, warn: bool}>
     */
    private function notes(array $accounts, HeldCash $held, iterable $transit, callable $zone, CarbonImmutable $now): array
    {
        $ids = array_map(fn (Account $a): int => $a->id, $accounts);
        $counts = SafeCount::query()->whereIn('account_id', $ids)->orderBy('id')->get()->keyBy('account_id');
        $statements = Statement::query()->whereIn('account_id', $ids)->orderBy('id')->get()->keyBy('account_id');
        $incoming = [];
        foreach ($transit as $t) {
            $incoming[$t->to_account_id] = ($incoming[$t->to_account_id] ?? 0) + $t->amount_minor;
        }
        $locale = app()->getLocale();
        $t = fn (string $key, array $replace = []): string => (string) __('finance::finance.overview.note.'.$key, $replace);

        $notes = [];
        foreach ($accounts as $a) {
            $day = fn (CarbonImmutable $at): string => $at->setTimezone($zone($a->branch_id))->settings(['locale' => $locale])->isoFormat('D MMM');
            if (isset($incoming[$a->id])) {
                $notes[$a->id] = ['text' => $t('incoming', ['amount' => Money::of($incoming[$a->id], $a->currency)->format($locale)]), 'warn' => false];
            } elseif ($a->kind === AccountKind::Hand) {
                $days = $held->days($a, $zone($a->branch_id), $now);
                if ($days !== null) {
                    $notes[$a->id] = ['text' => trans_choice('finance::finance.overview.note.held', $days, ['count' => $days]), 'warn' => $days >= 2];
                }
            } elseif ($a->kind === AccountKind::Safe) {
                $c = $counts->get($a->id);
                $notes[$a->id] = $c === null
                    ? ['text' => $t('never_counted'), 'warn' => false]
                    : ['text' => $t($c->counted_minor === $c->expected_minor ? 'counted_ok' : 'counted_gap', ['day' => $day($c->created_at)]), 'warn' => $c->counted_minor !== $c->expected_minor];
            } elseif (! $a->unsorted) {
                $s = $statements->get($a->id);
                if ($s !== null) {
                    $notes[$a->id] = ['text' => $t($s->balance_minor === $s->expected_minor ? 'statement_ok' : 'statement_gap', ['day' => $day($s->created_at)]), 'warn' => $s->balance_minor !== $s->expected_minor];
                }
            }
        }

        return $notes;
    }
}
