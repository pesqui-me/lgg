<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\ApprovalNotices;
use App\Modules\Finance\Support\ExpenseChecks;
use App\Modules\Finance\Support\ReceiptPhoto;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demande une dépense avant de la payer, quand les règles le veulent (au-delà du palier, ou une
 * catégorie comme les salaires). Rien ne sort du compte : le gérant de la salle ou la direction est
 * prévenu ; une fois la demande accordée, son auteur la paie. On peut aussi demander de son plein gré.
 */
final readonly class AskExpense
{
    public function __construct(
        private Branches $branches,
        private ExpenseChecks $checks,
        private ApprovalRules $rules,
        private StaffApprovals $staff,
        private ApprovalNotices $notices,
    ) {}

    public function handle(ExpenseInput $input): ExpenseRequest
    {
        if ($input->kind !== ExpenseKind::Expense) {
            throw FinanceRefused::because('ask_expense_only', 'kind');
        }
        if ($input->direction) {
            throw FinanceRefused::because('ask_direction', 'amount');
        }
        if (! $this->branches->exists($input->branchId)) {
            throw FinanceRefused::because('branch', 'branch');
        }
        $account = $this->checks->account($input);
        $category = $this->checks->category($input);
        $amount = Amounts::parse($input->amount, $account->currency, 'amount');
        if (! $amount->isPositive()) {
            throw FinanceRefused::because('amount_zero', 'amount');
        }
        $label = Str::squish($input->label);
        if (mb_strlen($label) < RecordExpense::LABEL_MIN) {
            throw FinanceRefused::because('label', 'label');
        }
        $shares = $this->checks->shares($input, $amount->amountMinor);
        $bill = $this->checks->recurring($input);
        // Le niveau qui accorde : celui des règles ; sous le palier, on demande quand même au gérant.
        $level = $this->rules->decide($input->branchId, $category, $amount)->level ?? ApprovalLevel::Manager;
        if ($level === ApprovalLevel::Manager && $input->by !== null && $this->staff->allows($input->by, $input->branchId, $level->ability())) {
            $level = ApprovalLevel::Direction;
        }
        $path = null;
        if ($input->photo !== null) {
            $path = 'finance/receipts/'.CarbonImmutable::now()->format('Y/m').'/'.Str::random(40).'.jpg';
            Storage::disk(ReceiptPhoto::DISK)->put($path, ReceiptPhoto::jpeg($input->photo));
        }
        $payee = mb_substr(Str::squish($input->payee), 0, RecordExpense::PAYEE_MAX);
        $note = mb_substr(Str::squish($input->note), 0, 255);

        $request = ExpenseRequest::query()->create([
            'branch_id' => $input->branchId,
            'account_id' => $account->id,
            'category_id' => $category?->id,
            'amount_minor' => $amount->amountMinor,
            'currency' => $account->currency,
            'payee' => $payee === '' ? null : $payee,
            'label' => mb_substr($label, 0, RecordExpense::LABEL_MAX),
            'note' => $note === '' ? null : $note,
            'photo_path' => $path,
            'shares' => count($shares) > 1 ? array_map(fn (array $s): int => $s[0], $shares) : null,
            'level' => $level,
            'created_by' => $input->by,
            'recurring_id' => $bill[0]->id ?? null,
            'recurring_month' => isset($bill[1]) ? $bill[1]->toDateString() : null,
        ]);
        $this->notices->asked($request);

        return $request;
    }
}
