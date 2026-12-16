<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Events\ApprovalAnswered;
use App\Modules\Finance\Events\ApprovalAsked;
use App\Modules\Finance\Models\Approval;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Identity\Contracts\StaffDirectory;

/** Prévient de ce qui attend un accord, et de la réponse. */
final readonly class ApprovalNotices
{
    public function __construct(private StaffDirectory $staff) {}

    public function asked(Expense|ExpenseRequest $subject): void
    {
        $before = $subject instanceof ExpenseRequest;
        $level = $before ? $subject->level : $subject->approval_level;
        ApprovalAsked::dispatch(
            $before ? Approval::REQUEST : Approval::EXPENSE,
            $subject->public_id,
            $level === ApprovalLevel::Direction,
            $before,
            $subject->branch_id,
            $subject->created_by,
            $this->name($subject->created_by),
            $this->what($subject),
            $subject->amount()->format((string) config('app.locale')),
            $subject->amount_minor,
            $this->link($subject),
        );
    }

    public function answered(Expense|ExpenseRequest $subject, bool $granted, ?int $by): void
    {
        $before = $subject instanceof ExpenseRequest;
        ApprovalAnswered::dispatch(
            $before ? Approval::REQUEST : Approval::EXPENSE,
            $subject->public_id,
            $granted,
            $before,
            $subject->branch_id,
            $subject->created_by,
            $this->name($by),
            $this->what($subject),
            $subject->amount()->format((string) config('app.locale')),
            $this->link($subject),
        );
    }

    private function what(Expense|ExpenseRequest $subject): string
    {
        return $subject->payee !== null ? $subject->label.' · '.$subject->payee : $subject->label;
    }

    private function link(Expense|ExpenseRequest $subject): string
    {
        return route('finance.expenses', ['voir' => 'approval'], false);
    }

    private function name(?int $staffId): string
    {
        return $staffId === null ? '' : ($this->staff->names([$staffId])[$staffId] ?? '');
    }
}
