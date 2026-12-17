<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Generator;

/**
 * L'export pour le comptable : toutes les opérations des comptes visibles sur une période, une ligne
 * par opération, avec la catégorie et son compte SYSCOHADA quand c'est une dépense (ou son annulation),
 * les montants en nombres (entrée, sortie) pour que le tableur les additionne.
 */
final readonly class LedgerExport
{
    public function __construct(private Branches $branches, private StaffDirectory $staff) {}

    /**
     * @return list<string>
     */
    public function header(): array
    {
        return array_map(fn (string $k): string => (string) __('finance::finance.export.col.'.$k),
            ['date', 'time', 'branch', 'account', 'kind', 'category', 'ledger', 'label', 'note', 'in', 'out', 'currency', 'receipt', 'by']);
    }

    /**
     * @param  list<int>  $accountIds
     * @return Generator<int, list<string|float|null>>
     */
    public function rows(array $accountIds, CarbonImmutable $from, CarbonImmutable $to, string $timezone): Generator
    {
        $entries = LedgerEntry::query()->withoutGlobalScopes()->with('account')
            ->whereIn('account_id', $accountIds)
            ->whereBetween('occurred_at', [$from->utc(), $to->utc()])
            ->orderBy('occurred_at')->orderBy('id')->get();

        // Les dépenses derrière les lignes : la ligne de la dépense, et celle de son annulation (qui
        // pointe la ligne d'origine).
        $originIds = $entries->filter(fn (LedgerEntry $e): bool => in_array($e->source_type, [Expenses::CANCEL, Expenses::CORRECT], true))
            ->map(fn (LedgerEntry $e): ?int => $e->source_id)->filter()->values()->all();
        $origins = LedgerEntry::query()->withoutGlobalScopes()->whereIn('id', $originIds)->pluck('source_id', 'id')->all();
        $expenseIds = $entries->where('source_type', Expenses::SOURCE)->pluck('source_id')->merge(array_values($origins))->filter()->unique()->values()->all();
        $expenses = Expense::query()->withoutGlobalScope('branch')->with('category.parent')->whereIn('id', $expenseIds)->get()->keyBy('id');

        $names = $this->branches->names();
        $people = $this->staff->names(array_values(array_unique(array_filter($entries->pluck('created_by')->all(), fn ($id): bool => is_int($id)))));

        foreach ($entries as $entry) {
            $expenseId = match ($entry->source_type) {
                Expenses::SOURCE => $entry->source_id,
                Expenses::CANCEL, Expenses::CORRECT => $origins[$entry->source_id] ?? null,
                default => null,
            };
            $expense = $expenseId !== null ? $expenses->get($expenseId) : null;
            $category = $expense?->category;
            $zone = ($entry->branch_id !== null ? $this->branches->timezone($entry->branch_id) : null) ?? $timezone;
            $at = $entry->occurred_at->setTimezone($zone);
            $amount = (float) Money::of(abs($entry->amount_minor), $entry->currency)->toDecimalString();

            yield [
                $at->format('Y-m-d'),
                $at->format('H:i'),
                $entry->branch_id !== null ? ($names[$entry->branch_id] ?? '') : (string) __('finance::finance.common'),
                $this->account($entry->account),
                $entry->kind->label(),
                $category !== null ? $this->category($category) : '',
                $category !== null ? ($category->ledger_account ?? ($category->parent !== null ? $category->parent->ledger_account : null) ?? '') : '',
                $entry->label ?? '',
                $entry->note ?? '',
                $entry->amount_minor > 0 ? $amount : null,
                $entry->amount_minor < 0 ? $amount : null,
                $entry->currency,
                $expense === null || $entry->kind !== EntryKind::Expense ? '' : (string) __($expense->photo_path !== null ? 'finance::finance.export.yes' : 'finance::finance.export.no'),
                $entry->created_by !== null ? ($people[$entry->created_by] ?? '') : '',
            ];
        }
    }

    private function account(Account $account): string
    {
        return $account->title();
    }

    private function category(Category $category): string
    {
        return $category->parent !== null ? $category->parent->title().' › '.$category->title() : $category->title();
    }
}
