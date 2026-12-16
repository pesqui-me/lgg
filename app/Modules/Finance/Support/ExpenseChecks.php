<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Les vérifications communes à une dépense notée et à une dépense demandée avant de payer : le compte,
 * la catégorie, la date, la répartition entre les salles.
 */
final readonly class ExpenseChecks
{
    public function __construct(private Branches $branches) {}

    public function account(ExpenseInput $input): Account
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

    public function category(ExpenseInput $input): ?Category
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

    public function day(ExpenseInput $input): CarbonImmutable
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
    public function moment(CarbonImmutable $day, int $branchId): CarbonImmutable
    {
        $tz = $this->branches->timezone($branchId) ?? (string) config('app.timezone');
        $now = CarbonImmutable::now($tz);

        return $day->isSameDay($now) ? $now : $day->setTime(12, 0);
    }

    /**
     * @return array<int, array{0: int, 1: int}> salle => [pourcentage, montant]
     */
    public function shares(ExpenseInput $input, int $amountMinor): array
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
