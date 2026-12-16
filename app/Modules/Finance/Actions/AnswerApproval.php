<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Approval;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Support\ApprovalNotices;
use App\Modules\Identity\Contracts\StaffApprovals;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Accorde ou refuse une dépense qui attend : une demande faite avant de payer (accordée : son auteur
 * peut payer), ou une dépense payée à valider (refusée : elle reste au journal, marquée « à
 * régulariser » ; la correction passe par le relevé). Le gérant répond à son palier dans sa salle, la
 * direction à tous ; personne ne répond à sa propre demande, sauf la direction.
 */
final readonly class AnswerApproval
{
    public const int NOTE_MAX = 255;

    public function __construct(private StaffApprovals $staff, private ApprovalNotices $notices) {}

    public function handle(string $subject, string $publicId, bool $yes, int $by, string $note = ''): Approval
    {
        $target = match ($subject) {
            Approval::REQUEST => ExpenseRequest::query()->with('approval')->where('public_id', $publicId)->first(),
            Approval::EXPENSE => Expense::query()->with(['approval', 'cancellation'])->where('public_id', $publicId)->first(),
            default => null,
        };
        $level = $target instanceof ExpenseRequest ? $target->level : $target?->approval_level;
        if ($target === null || $level === null) {
            throw FinanceRefused::because('approval_missing');
        }
        $pending = $target instanceof ExpenseRequest ? $target->state() === 'pending' : $target->awaitsApproval();
        if (! $pending) {
            throw FinanceRefused::because('approval_done');
        }
        $direction = $this->staff->allows($by, $target->branch_id, ApprovalLevel::Direction->ability());
        if (! $direction && ($level === ApprovalLevel::Direction || ! $this->staff->allows($by, $target->branch_id, $level->ability()))) {
            throw FinanceRefused::because('approval_not_yours', '', ['level' => $level->label()]);
        }
        if (! $direction && $target->created_by === $by) {
            throw FinanceRefused::because('approval_own');
        }
        $note = mb_substr(Str::squish($note), 0, self::NOTE_MAX);
        if (! $yes && $note === '' && $subject === Approval::EXPENSE) {
            throw FinanceRefused::because('approval_why', 'note');
        }
        try {
            $approval = Approval::query()->create([
                'subject_type' => $subject,
                'subject_id' => $target->id,
                'decision' => $yes ? Approval::YES : Approval::NO,
                'note' => $note === '' ? null : $note,
                'decided_by' => $by,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw FinanceRefused::because('approval_done');
        }
        $this->notices->answered($target, $yes, $by);

        return $approval;
    }
}
