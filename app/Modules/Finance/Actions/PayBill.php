<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Events\ApprovalClosed;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Identity\Contracts\StaffApprovals;

/**
 * Paie une échéance en un geste : une vraie dépense, préremplie (montant, catégorie, bénéficiaire,
 * répartition), avec le compte et le montant du jour. Le circuit d'accord s'applique : si la direction
 * doit accorder d'abord, c'est une demande qui part, liée à l'échéance.
 */
final readonly class PayBill
{
    public function __construct(
        private RecordExpense $record,
        private AskExpense $ask,
        private ApprovalRules $rules,
        private StaffApprovals $staff,
    ) {}

    public function handle(string $publicId, string $month, string $accountId, string $amount, int $by, bool $direction = false, string $note = '', ?string $photo = null): Expense|ExpenseRequest
    {
        $recurring = Recurring::query()->with('category')->where('public_id', $publicId)->first();
        if ($recurring === null || ! $recurring->category instanceof Category) {
            throw FinanceRefused::because('bill_missing');
        }
        $shares = [];
        foreach ($recurring->shares ?? [] as $branchId => $percent) {
            $shares[(int) $branchId] = (int) $percent;
        }
        $typed = trim($amount) === '' ? $recurring->amount()->toDecimalString() : $amount;
        $input = new ExpenseInput(
            kind: ExpenseKind::Expense,
            branchId: $recurring->branch_id,
            accountId: $accountId,
            amount: $typed,
            categoryId: $recurring->category->public_id,
            label: $recurring->label,
            payee: $recurring->payee ?? '',
            note: $note,
            photo: $photo,
            shares: $shares,
            by: $by,
            direction: $direction,
            recurringId: $recurring->public_id,
            recurringMonth: $month,
        );
        $decision = $this->rules->decide($recurring->branch_id, $recurring->category, Amounts::parse($typed, $recurring->currency, 'amount'));
        $manager = $this->staff->allows($by, $recurring->branch_id, ApprovalLevel::Manager->ability());
        $paid = $decision->step($manager, $direction) === 'before' ? $this->ask->handle($input) : $this->record->handle($input);
        ApprovalClosed::dispatch('bill', $recurring->public_id.'@'.$month);

        return $paid;
    }
}
