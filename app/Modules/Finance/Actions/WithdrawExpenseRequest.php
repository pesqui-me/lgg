<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Events\ApprovalClosed;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Approval;
use App\Modules\Finance\Models\ExpenseRequest;
use Illuminate\Database\UniqueConstraintViolationException;

/** Retire une demande qui attend encore sa réponse (son auteur seulement) : l'élément « à traiter » se ferme. */
final readonly class WithdrawExpenseRequest
{
    public function handle(string $publicId, int $by): void
    {
        $request = ExpenseRequest::query()->with(['approval', 'expense'])->where('public_id', $publicId)->first();
        if ($request === null) {
            throw FinanceRefused::because('approval_missing');
        }
        if ($request->created_by !== $by) {
            throw FinanceRefused::because('withdraw_own');
        }
        if ($request->state() !== 'pending') {
            throw FinanceRefused::because('approval_done');
        }
        try {
            Approval::query()->create(['subject_type' => Approval::REQUEST, 'subject_id' => $request->id, 'decision' => Approval::WITHDRAWN, 'decided_by' => $by]);
        } catch (UniqueConstraintViolationException) {
            throw FinanceRefused::because('approval_done');
        }
        ApprovalClosed::dispatch(Approval::REQUEST, $request->public_id);
    }
}
