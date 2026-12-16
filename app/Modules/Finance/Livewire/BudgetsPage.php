<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Actions\CopyBudgets;
use App\Modules\Finance\Actions\SetBudget;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Queries\Budgets;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Trésorerie › Budgets : pour chaque catégorie qui a un budget ce mois-ci, ce qui est dépensé en face,
 * salle par salle. La direction pose, change, retire ou reprend les budgets du mois précédent ; le gérant
 * voit ceux de sa salle. Facultatif : un dépassement prévient, il ne bloque jamais.
 */
#[Layout('layouts::admin')]
final class BudgetsPage extends Component
{
    #[Url(as: 'mois')]
    public string $month = '';

    /** La case ouverte : « salle:catégorie ». */
    public string $cell = '';

    public string $cellAmount = '';

    /**
     * Catégories ajoutées à l'écran, pas encore budgétées.
     *
     * @var list<string>
     */
    public array $added = [];

    public string $adding = '';

    public string $notice = '';

    public string $error = '';

    public string $errorField = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('finance.view'), 403);
    }

    public function edit(string $cell, Budgets $budgets): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        [$branchId, $categoryId] = $this->split($cell);
        $this->reset('error', 'errorField', 'notice');
        $this->cell = $cell;
        $budget = $budgets->of([$branchId], $this->monthStart())->first(fn (Budget $b): bool => $b->category?->public_id === $categoryId);
        $this->cellAmount = $budget !== null ? $this->plain($budget->amount()) : '';
    }

    public function save(SetBudget $set): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        [$branchId, $categoryId] = $this->split($this->cell);
        try {
            $set->handle($branchId, $categoryId, $this->monthStart()->format('Y-m'), $this->cellAmount, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'cell';

            return;
        }
        $this->reset('cell', 'cellAmount', 'error', 'errorField');
        $this->notice = Translate::text('finance::finance.budgets.saved');
    }

    public function remove(SetBudget $set): void
    {
        $this->cellAmount = '';
        $this->save($set);
    }

    public function updatedAdding(string $value): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        if ($value !== '' && Category::query()->where('public_id', $value)->exists() && ! in_array($value, $this->added, true)) {
            $this->added[] = $value;
        }
        $this->adding = '';
    }

    public function copy(string $from, CopyBudgets $copy, BranchContext $context, Branches $branches): void
    {
        abort_unless(Gate::allows('finance.configure'), 403);
        $to = $this->monthStart()->format('Y-m');
        $total = 0;
        foreach ($this->branchIds($context, $branches) as $branchId) {
            try {
                $total += $copy->handle($branchId, $from, $to, $this->actorId());
            } catch (FinanceRefused) {
                continue;
            }
        }
        $this->reset('error', 'errorField');
        $this->notice = trans_choice('finance::finance.budgets.copied', $total, ['count' => $total]);
    }

    public function render(BranchContext $context, Branches $branches, Budgets $budgets, Settings $settings, FinanceRules $rules): View
    {
        $direction = Gate::allows('finance.configure');
        $month = $this->monthStart();
        $ids = $this->branchIds($context, $branches);
        $names = $branches->names($ids);
        $currency = (string) $settings->get('organization.currency');
        $list = $budgets->of($ids, $month);
        $spent = $budgets->spent($ids, $month);
        $previous = $budgets->of($ids, $month->subMonth());

        // Les lignes : les catégories budgétées dans une des salles affichées, et celles qu'on vient d'ajouter.
        $categoryIds = $list->pluck('category_id')->all();
        $extra = Category::query()->whereIn('public_id', $this->added)->pluck('id')->all();
        $rows = Category::query()->with('parent')->whereIn('id', array_unique([...$categoryIds, ...$extra]))->orderBy('position')->get();
        $cells = [];
        foreach ($list as $b) {
            $cells[$b->category_id][$b->branch_id] = $b;
        }
        $totals = [];
        foreach ($ids as $id) {
            $planned = $list->where('branch_id', $id);
            $used = 0;
            foreach ($planned as $b) {
                // Une catégorie de premier niveau compte déjà ses sous-catégories : pas de double compte.
                if ($b->category?->parent_id !== null && $planned->contains('category_id', $b->category->parent_id)) {
                    continue;
                }
                $used += $spent[$id][$b->category_id] ?? 0;
            }
            $totals[$id] = [
                'budget' => $planned->filter(fn (Budget $b): bool => ! ($b->category?->parent_id !== null && $planned->contains('category_id', $b->category->parent_id)))->sum('amount_minor'),
                'spent' => $used,
                'warn' => $rules->budgetWarn($id),
                'empty' => $planned->isEmpty(),
            ];
        }

        return view('finance::livewire.budgets', [
            'rows' => $rows,
            'cells' => $cells,
            'spent' => $spent,
            'totals' => $totals,
            'branches' => $names,
            'ids' => $ids,
            'direction' => $direction,
            'currency' => $currency,
            'monthStart' => $month,
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->format('Y-m'),
            'canCopy' => $direction && $previous->isNotEmpty() && collect($ids)->contains(fn (int $id): bool => $totals[$id]['empty'] && $previous->contains('branch_id', $id)),
            'choices' => $direction ? $budgets->categories()->reject(fn (Category $c): bool => $rows->contains('id', $c->id)) : collect(),
            'locale' => app()->getLocale(),
            'money' => fn (int $minor): Money => Money::of($minor, $currency),
        ])->title(Translate::text('finance::finance.budgets.title'));
    }

    /**
     * Les salles affichées : celle choisie, ou toutes.
     *
     * @return list<int>
     */
    private function branchIds(BranchContext $context, Branches $branches): array
    {
        return $context->id() !== null ? [$context->id()] : $branches->activeIds();
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function split(string $cell): array
    {
        $parts = explode(':', $cell, 2);
        abort_unless(count($parts) === 2 && ctype_digit($parts[0]), 404);

        return [(int) $parts[0], $parts[1]];
    }

    private function plain(Money $money): string
    {
        return number_format(abs($money->amountMinor) / (10 ** $money->currency->minorDigits), $money->currency->minorDigits, ',', ' ');
    }

    private function monthStart(): CarbonImmutable
    {
        $tz = (string) config('app.timezone');
        try {
            $m = $this->month !== '' ? CarbonImmutable::createFromFormat('!Y-m', $this->month, $tz) : null;
        } catch (Throwable) {
            $m = null;
        }
        $settings = app(Settings::class);
        $today = CarbonImmutable::now((string) $settings->get('organization.timezone'));

        return $m instanceof CarbonImmutable ? $m->startOfMonth() : CarbonImmutable::create($today->year, $today->month, 1, 0, 0, 0, $tz) ?? $today->startOfMonth();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
