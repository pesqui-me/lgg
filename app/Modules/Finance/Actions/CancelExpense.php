<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Events\ApprovalClosed;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Approval;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseCancellation;
use App\Modules\Finance\Queries\Expenses;
use App\Modules\Finance\Support\Ledger;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Annule une dépense dans les 15 minutes (par la personne qui l'a notée, ou la direction) : son
 * écriture inverse va au registre, la dépense reste visible, barrée. Après, elle se corrige.
 */
final readonly class CancelExpense
{
    public function __construct(private Ledger $ledger, private Expenses $expenses) {}

    public function handle(string $publicId, ?int $by = null, bool $direction = false): Expense
    {
        return DB::transaction(function () use ($publicId, $by, $direction): Expense {
            $expense = Expense::query()->withoutGlobalScope('branch')->where('public_id', $publicId)->lockForUpdate()->first();
            if ($expense === null) {
                throw FinanceRefused::because('expense_missing');
            }
            if (! $direction && $expense->created_by !== $by) {
                throw FinanceRefused::because('expense_not_yours');
            }
            if ($expense->fromDrawer()) {
                throw FinanceRefused::because('expense_from_drawer');
            }
            if ($expense->isCancelled()) {
                throw FinanceRefused::because('expense_cancelled');
            }
            if (! $this->expenses->cancellable($expense)) {
                throw FinanceRefused::because('expense_too_late', '', ['minutes' => Expenses::CANCEL_MINUTES]);
            }
            $entry = $this->expenses->entry($expense);
            if ($entry !== null) {
                $this->ledger->post($entry->account, EntryKind::Reversal, -$entry->amount_minor, $entry->currency, CarbonImmutable::now(), $entry->branch_id, [
                    'source_type' => Expenses::CANCEL, 'source_id' => $entry->id, 'by' => $by,
                    'label' => Translate::text('finance::finance.entries.cancelled', ['label' => (string) $entry->label]),
                ]);
            }
            ExpenseCancellation::query()->create(['expense_id' => $expense->id, 'created_by' => $by]);
            if ($expense->approval_level !== null) {
                // Annulée avant d'être validée : plus rien à valider.
                ApprovalClosed::dispatch(Approval::EXPENSE, $expense->public_id);
            }

            return $expense->load('cancellation');
        });
    }
}
