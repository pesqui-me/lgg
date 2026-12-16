<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;

/**
 * Paie une demande accordée : elle devient une dépense, datée du jour, au montant et dans la catégorie
 * accordés. Le compte peut changer (on paie parfois autrement que prévu).
 */
final readonly class PayExpenseRequest
{
    public function __construct(private RecordExpense $record) {}

    public function handle(string $publicId, string $accountId, int $by, bool $direction = false): Expense
    {
        $request = ExpenseRequest::query()->with(['category', 'recurring'])->where('public_id', $publicId)->first();
        if ($request === null || $request->category === null) {
            throw FinanceRefused::because('request_missing');
        }

        $shares = [];
        foreach ($request->shares ?? [] as $branchId => $percent) {
            $shares[(int) $branchId] = (int) $percent;
        }

        return $this->record->handle(new ExpenseInput(
            kind: ExpenseKind::Expense,
            branchId: $request->branch_id,
            accountId: $accountId,
            amount: $request->amount()->toDecimalString(),
            categoryId: $request->category->public_id,
            label: $request->label,
            payee: $request->payee ?? '',
            note: $request->note ?? '',
            shares: $shares,
            by: $by,
            direction: $direction,
            requestId: $request->public_id,
            recurringId: $request->recurring?->public_id,
            recurringMonth: $request->recurring_month?->format('Y-m') ?? '',
        ));
    }
}
