<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\CorrectionInput;
use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Events\ApprovalClosed;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Approval;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseCancellation;
use App\Modules\Finance\Models\ExpenseCorrection;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Queries\Closings;
use App\Modules\Finance\Queries\Expenses;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Corrige une dépense après les 15 minutes : le compte, la catégorie, le montant ou la date. Rien n'est
 * effacé : la dépense d'origine est annulée par son écriture inverse et reste visible, barrée, avec le
 * motif ; la bonne est notée à sa place (même bénéficiaire, même répartition, même justificatif).
 * Par la personne qui l'a notée, le gérant de la salle ou la direction ; jamais dans un mois clôturé.
 */
final readonly class CorrectExpense
{
    public const int REASON_MIN = 3;

    public function __construct(
        private Ledger $ledger,
        private Expenses $expenses,
        private RecordExpense $record,
        private Closings $closings,
        private StaffApprovals $staff,
    ) {}

    public function handle(string $publicId, CorrectionInput $change): Expense
    {
        $reason = mb_substr(Str::squish($change->reason), 0, 255);

        return DB::transaction(function () use ($publicId, $change, $reason): Expense {
            $expense = Expense::query()->withoutGlobalScope('branch')->with(['account', 'category', 'shares', 'correction', 'approval'])
                ->where('public_id', $publicId)->lockForUpdate()->first();
            if ($expense === null) {
                throw FinanceRefused::because('expense_missing');
            }
            $by = $change->by;
            $allowed = $change->direction || ($by !== null && ($expense->created_by === $by || $this->staff->allows($by, $expense->branch_id, 'finance.approve')));
            if (! $allowed) {
                throw FinanceRefused::because('correct_not_yours');
            }
            if ($expense->fromDrawer()) {
                throw FinanceRefused::because('expense_from_drawer');
            }
            if ($expense->isCancelled()) {
                throw FinanceRefused::because($expense->correction !== null ? 'correct_done' : 'expense_cancelled');
            }
            if ($this->closings->isClosed($expense->occurred_on)) {
                throw FinanceRefused::because('month_closed');
            }
            if (mb_strlen($reason) < self::REASON_MIN) {
                throw FinanceRefused::because('correct_why', 'reason');
            }
            $account = $change->accountId ?? $expense->account->public_id ?? '';
            $category = $change->categoryId ?? $expense->category->public_id ?? '';
            $amount = $change->amount ?? $expense->amount()->toDecimalString();
            $date = $change->date ?? $expense->occurred_on->format('Y-m-d');
            $same = $account === ($expense->account->public_id ?? '') && $category === ($expense->category->public_id ?? '')
                && $date === $expense->occurred_on->format('Y-m-d') && $this->sameAmount($amount, $expense);
            if ($same) {
                throw FinanceRefused::because('correct_nothing');
            }

            $pending = $expense->approval_level !== null && $expense->approval === null ? $expense->approval_level : null;

            // L'ancienne : son écriture inverse, et elle passe « annulée ».
            $entry = $this->expenses->entry($expense);
            if ($entry !== null) {
                $this->ledger->post($entry->account, EntryKind::Reversal, -$entry->amount_minor, $entry->currency, CarbonImmutable::now(), $entry->branch_id, [
                    'source_type' => Expenses::CORRECT, 'source_id' => $entry->id, 'by' => $by,
                    'label' => Translate::text('finance::finance.entries.corrected', ['label' => (string) $entry->label]),
                    'note' => $reason,
                ]);
            }
            ExpenseCancellation::query()->create(['expense_id' => $expense->id, 'created_by' => $by]);
            if ($pending !== null) {
                // Ce qui restait à valider passe à la bonne dépense.
                ApprovalClosed::dispatch(Approval::EXPENSE, $expense->public_id);
            }

            // La bonne.
            $shares = [];
            foreach ($expense->shares as $share) {
                $shares[$share->branch_id] = $share->percent;
            }
            $replacement = $this->record->handle(new ExpenseInput(
                kind: $expense->kind,
                branchId: $expense->branch_id,
                accountId: $account,
                amount: $amount,
                date: $date,
                categoryId: $category,
                label: $expense->label,
                payee: $expense->payee ?? '',
                note: $expense->note ?? '',
                shares: count($shares) > 1 ? $shares : [],
                by: $by,
                direction: $change->direction,
                recurringId: $expense->recurring_id !== null ? Recurring::query()->withoutGlobalScope('branch')->whereKey($expense->recurring_id)->value('public_id') : null,
                recurringMonth: $expense->recurring_month?->format('Y-m') ?? '',
                correcting: true,
                correctsMinor: $expense->amount_minor,
                correctsLevel: $pending,
            ));
            if ($expense->photo_path !== null) {
                $replacement->update(['photo_path' => $expense->photo_path, 'photo_added_at' => $expense->photo_added_at]);
            }
            ExpenseCorrection::query()->create([
                'expense_id' => $expense->id,
                'replacement_id' => $replacement->id,
                'reason' => $reason,
                'created_by' => $by,
            ]);

            return $replacement;
        });
    }

    private function sameAmount(string $typed, Expense $expense): bool
    {
        try {
            return Amounts::parse($typed, $expense->currency, 'amount')->amountMinor === $expense->amount_minor;
        } catch (FinanceRefused) {
            return false;
        }
    }
}
