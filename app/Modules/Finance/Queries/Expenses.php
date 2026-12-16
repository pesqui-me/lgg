<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\LedgerEntry;
use Carbon\CarbonImmutable;

/** L'écriture d'une dépense au registre, et ce qu'on peut encore en faire. */
final readonly class Expenses
{
    public const string SOURCE = 'expense';

    public const string CANCEL = 'expense_cancel';

    /** L'écriture inverse d'une dépense corrigée. */
    public const string CORRECT = 'expense_correct';

    /** Une dépense s'annule dans les 15 minutes ; après, elle se corrige. */
    public const int CANCEL_MINUTES = 15;

    public function entry(Expense $expense): ?LedgerEntry
    {
        return LedgerEntry::query()->where('source_type', self::SOURCE)->where('source_id', $expense->id)->first();
    }

    public function cancellable(Expense $expense, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return ! $expense->fromDrawer() && ! $expense->isCancelled()
            && $expense->created_at->greaterThan($now->subMinutes(self::CANCEL_MINUTES));
    }

    /**
     * Les noms déjà utilisés comme bénéficiaires, les plus récents d'abord (pour les proposer).
     *
     * @return list<string>
     */
    public function payees(?int $branchId, int $limit = 30): array
    {
        /** @var list<string> $names */
        $names = Expense::query()->withoutGlobalScope('branch')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereNotNull('payee')->where('payee', '!=', '')
            ->groupBy('payee')->orderByRaw('MAX(id) DESC')->limit($limit)->pluck('payee')->all();

        return $names;
    }
}
