<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseShare;
use App\Modules\Finance\Queries\Expenses;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Finance\Support\ReceiptPhoto;
use App\Modules\Organization\Contracts\Branches;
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

    public function __construct(private Ledger $ledger, private Branches $branches) {}

    public function handle(ExpenseInput $input): Expense
    {
        if ($input->kind->ownerOnly() && ! $input->direction) {
            throw FinanceRefused::because('owner_only', 'kind');
        }
        if (! $this->branches->exists($input->branchId)) {
            throw FinanceRefused::because('branch', 'branch');
        }
        $account = $this->account($input);
        $category = $this->category($input);
        $amount = Amounts::parse($input->amount, $account->currency, 'amount');
        if (! $amount->isPositive()) {
            throw FinanceRefused::because('amount_zero', 'amount');
        }
        $day = $this->day($input);
        $label = Str::squish($input->label);
        if ($label === '' && $category === null) {
            $label = $input->kind->label();
        }
        if (mb_strlen($label) < self::LABEL_MIN) {
            throw FinanceRefused::because('label', 'label');
        }
        $payee = mb_substr(Str::squish($input->payee), 0, self::PAYEE_MAX);
        $note = mb_substr(Str::squish($input->note), 0, 255);
        $shares = $this->shares($input, $amount->amountMinor);
        $jpeg = $input->photo !== null ? ReceiptPhoto::jpeg($input->photo) : null;

        $path = null;
        if ($jpeg !== null) {
            $path = 'finance/receipts/'.$day->format('Y/m').'/'.Str::random(40).'.jpg';
            Storage::disk(ReceiptPhoto::DISK)->put($path, $jpeg);
        }

        try {
            return DB::transaction(function () use ($input, $account, $category, $amount, $day, $label, $payee, $note, $shares, $path): Expense {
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
                    'created_by' => $input->by,
                ]);
                foreach ($shares as $branchId => [$percent, $part]) {
                    ExpenseShare::query()->create(['expense_id' => $expense->id, 'branch_id' => $branchId, 'percent' => $percent, 'amount_minor' => $part]);
                }
                $this->ledger->post($account, $input->kind->entryKind(), $input->kind->sign() * $amount->amountMinor, $account->currency, $this->moment($day, $input->branchId), $input->branchId, [
                    'source_type' => Expenses::SOURCE,
                    'source_id' => $expense->id,
                    'label' => $payee !== '' ? $payee.' · '.$label : $label,
                    'note' => $note === '' ? null : $note,
                    'by' => $input->by,
                ]);

                return $expense;
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk(ReceiptPhoto::DISK)->delete($path);
            }
            throw $e;
        }
    }

    private function account(ExpenseInput $input): Account
    {
        $account = Account::query()->where('public_id', $input->accountId)->first();
        if ($account === null || $account->isArchived() || $account->unsorted) {
            throw FinanceRefused::because('account_missing', 'account');
        }
        if ($account->branch_id !== null && $account->branch_id !== $input->branchId) {
            throw FinanceRefused::because('account_other_branch', 'account');
        }
        if ($account->kind === AccountKind::Hand && ! $input->direction && $account->holder_id !== $input->by) {
            throw FinanceRefused::because('not_your_hand', 'account');
        }

        return $account;
    }

    private function category(ExpenseInput $input): ?Category
    {
        $flow = $input->kind->flow();
        if ($flow === null) {
            return null;
        }
        $category = $input->categoryId === '' ? null
            : Category::query()->with('parent')->where('public_id', $input->categoryId)->where('flow', $flow)->whereNotNull('parent_id')->first();
        if ($category === null || $category->isArchived()) {
            throw FinanceRefused::because('pick_category', 'category');
        }

        return $category;
    }

    private function day(ExpenseInput $input): CarbonImmutable
    {
        $tz = $this->branches->timezone($input->branchId) ?? (string) config('app.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        if (trim($input->date) === '') {
            return $today;
        }
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', trim($input->date), $tz);
        } catch (Throwable) {
            $day = null;
        }
        if (! $day instanceof CarbonImmutable) {
            throw FinanceRefused::because('date', 'date');
        }
        if ($day->greaterThan($today)) {
            throw FinanceRefused::because('date_future', 'date');
        }
        if (! $input->direction && $day->lessThan($today->subDays(FinanceRules::BACKDATE_DAYS))) {
            throw FinanceRefused::because('date_too_old', 'date', ['days' => FinanceRules::BACKDATE_DAYS]);
        }

        return $day;
    }

    /** Aujourd'hui : maintenant ; un autre jour : midi, heure de la salle. */
    private function moment(CarbonImmutable $day, int $branchId): CarbonImmutable
    {
        $tz = $this->branches->timezone($branchId) ?? (string) config('app.timezone');
        $now = CarbonImmutable::now($tz);

        return $day->isSameDay($now) ? $now : $day->setTime(12, 0);
    }

    /**
     * @return array<int, array{0: int, 1: int}> salle => [pourcentage, montant]
     */
    private function shares(ExpenseInput $input, int $amountMinor): array
    {
        $wanted = array_filter($input->shares, fn (int $p): bool => $p > 0);
        if ($wanted === [] || $input->kind->ownerOnly()) {
            return [$input->branchId => [100, $amountMinor]];
        }
        $total = 0;
        foreach ($wanted as $branchId => $percent) {
            if (! $this->branches->exists($branchId) || $percent > 100) {
                throw FinanceRefused::because('shares', 'shares');
            }
            $total += $percent;
        }
        if ($total !== 100) {
            throw FinanceRefused::because('shares_total', 'shares', ['total' => $total]);
        }
        // Chaque salle reçoit sa part arrondie ; le reste va à la salle de la dépense (ou à la première).
        $first = array_key_exists($input->branchId, $wanted) ? $input->branchId : (int) array_key_first($wanted);
        $given = 0;
        foreach ($wanted as $branchId => $percent) {
            $given += intdiv($amountMinor * $percent, 100);
        }
        $out = [];
        foreach ($wanted as $branchId => $percent) {
            $part = intdiv($amountMinor * $percent, 100) + ($branchId === $first ? $amountMinor - $given : 0);
            $out[$branchId] = [$percent, $part];
        }

        return $out;
    }
}
