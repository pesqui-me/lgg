<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Models\ExpenseShare;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Finance\Queries\Expenses;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\ApprovalNotices;
use App\Modules\Finance\Support\BudgetWatch;
use App\Modules\Finance\Support\ExpenseChecks;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Finance\Support\ReceiptPhoto;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Note une dépense (ou une autre entrée, un apport, un prélèvement) : le compte avec lequel on a payé,
 * la catégorie, le bénéficiaire, le justificatif, et au besoin sa répartition entre les salles.
 * L'écriture va au registre du compte. Un solde qui passe sous zéro est signalé à l'écran, jamais
 * refusé ; un justificatif manquant est signalé, jamais exigé. La date va jusqu'à 31 jours en arrière
 * (au-delà : la direction), jamais dans le futur.
 */
final readonly class RecordExpense
{
    public const int LABEL_MIN = 2;

    public const int LABEL_MAX = 200;

    public const int PAYEE_MAX = 120;

    public function __construct(
        private Ledger $ledger,
        private Branches $branches,
        private ExpenseChecks $checks,
        private ApprovalRules $approvals,
        private StaffApprovals $staff,
        private ApprovalNotices $notices,
        private BudgetWatch $budgets,
    ) {}

    public function handle(ExpenseInput $input): Expense
    {
        if ($input->kind->ownerOnly() && ! $input->direction) {
            throw FinanceRefused::because('owner_only', 'kind');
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
        $day = $this->checks->day($input);
        $label = Str::squish($input->label);
        if ($label === '' && $category === null) {
            $label = $input->kind->label();
        }
        if (mb_strlen($label) < self::LABEL_MIN) {
            throw FinanceRefused::because('label', 'label');
        }
        $payee = mb_substr(Str::squish($input->payee), 0, self::PAYEE_MAX);
        $note = mb_substr(Str::squish($input->note), 0, 255);
        $shares = $this->checks->shares($input, $amount->amountMinor);
        $request = $this->request($input);
        $bill = $this->checks->recurring($input);
        $level = $this->level($input, $request, $category, $amount);
        $jpeg = $input->photo !== null ? ReceiptPhoto::jpeg($input->photo) : null;

        $path = $request?->photo_path;
        if ($jpeg !== null) {
            $path = 'finance/receipts/'.$day->format('Y/m').'/'.Str::random(40).'.jpg';
            Storage::disk(ReceiptPhoto::DISK)->put($path, $jpeg);
        }

        try {
            $expense = DB::transaction(function () use ($input, $account, $category, $amount, $day, $label, $payee, $note, $shares, $path, $request, $level, $bill): Expense {
                if ($request !== null) {
                    // Une demande se paie une seule fois, même si deux personnes appuient en même temps.
                    ExpenseRequest::query()->whereKey($request->id)->lockForUpdate()->first();
                    if (Expense::query()->withoutGlobalScope('branch')->where('request_id', $request->id)->exists()) {
                        throw FinanceRefused::because('request_paid');
                    }
                }
                $expense = Expense::query()->create([
                    'branch_id' => $input->branchId,
                    'kind' => $input->kind,
                    'account_id' => $account->id,
                    'category_id' => $category?->id,
                    'amount_minor' => $amount->amountMinor,
                    'currency' => $account->currency,
                    'occurred_on' => $day->toDateString(),
                    'payee' => $payee === '' ? null : $payee,
                    'label' => mb_substr($label, 0, self::LABEL_MAX),
                    'note' => $note === '' ? null : $note,
                    'photo_path' => $path,
                    'photo_added_at' => $path !== null ? CarbonImmutable::now() : null,
                    'approval_level' => $level,
                    'request_id' => $request?->id,
                    'recurring_id' => $bill[0]->id ?? null,
                    'recurring_month' => isset($bill[1]) ? $bill[1]->toDateString() : null,
                    'created_by' => $input->by,
                ]);
                foreach ($shares as $branchId => [$percent, $part]) {
                    ExpenseShare::query()->create(['expense_id' => $expense->id, 'branch_id' => $branchId, 'percent' => $percent, 'amount_minor' => $part]);
                }
                $this->ledger->post($account, $input->kind->entryKind(), $input->kind->sign() * $amount->amountMinor, $account->currency, $this->checks->moment($day, $input->branchId), $input->branchId, [
                    'source_type' => Expenses::SOURCE,
                    'source_id' => $expense->id,
                    'label' => $payee !== '' ? $payee.' · '.$label : $label,
                    'note' => $note === '' ? null : $note,
                    'by' => $input->by,
                ]);

                return $expense;
            });
        } catch (Throwable $e) {
            if ($path !== null && $path !== $request?->photo_path) {
                Storage::disk(ReceiptPhoto::DISK)->delete($path);
            }
            throw $e;
        }
        if ($level !== null) {
            $this->notices->asked($expense);
        }
        $this->budgets->after($expense);

        return $expense;
    }

    /** La demande accordée que paie cette dépense, vérifiée. */
    private function request(ExpenseInput $input): ?ExpenseRequest
    {
        if ($input->requestId === null) {
            return null;
        }
        $request = ExpenseRequest::query()->with(['approval', 'expense'])->where('public_id', $input->requestId)->first();
        if ($request === null || $request->branch_id !== $input->branchId) {
            throw FinanceRefused::because('request_missing');
        }

        return match ($request->state()) {
            'granted' => $request,
            'paid' => throw FinanceRefused::because('request_paid'),
            default => throw FinanceRefused::because('request_not_granted'),
        };
    }

    /**
     * Le niveau qui doit valider cette dépense après coup (payer puis valider), ou null. Refuse de payer
     * sans accord ce que les règles demandent d'accorder avant.
     */
    private function level(ExpenseInput $input, ?ExpenseRequest $request, ?Category $category, Money $amount): ?ApprovalLevel
    {
        if ($request !== null || $input->kind !== ExpenseKind::Expense) {
            return null;
        }
        if ($input->correctsMinor !== null && $amount->amountMinor <= $input->correctsMinor) {
            // Une correction qui ne coûte pas plus : l'accord déjà donné (ou encore attendu) suit.
            return $input->correctsLevel;
        }
        $decision = $this->approvals->decide($input->branchId, $category, $amount);
        $by = $input->by;
        $manager = $by !== null && $this->staff->allows($by, $input->branchId, ApprovalLevel::Manager->ability());
        $direction = $input->direction || ($by !== null && $this->staff->allows($by, $input->branchId, ApprovalLevel::Direction->ability()));

        return match ($decision->step($manager, $direction)) {
            'before' => throw FinanceRefused::because('ask_first', 'amount', ['level' => $decision->level?->label() ?? '']),
            'after' => $decision->level,
            default => null,
        };
    }
}
