<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Data\RecurringInput;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\ExpenseChecks;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Crée ou modifie une dépense qui revient (la direction). Une modification vaut pour les échéances à
 * venir : celles déjà payées gardent leur dépense.
 */
final readonly class SaveRecurring
{
    public function __construct(private Branches $branches, private ExpenseChecks $checks, private Settings $settings) {}

    public function handle(RecurringInput $input, ?string $publicId = null): Recurring
    {
        if (! $this->branches->exists($input->branchId)) {
            throw FinanceRefused::because('branch', 'branch');
        }
        $existing = null;
        if ($publicId !== null) {
            $existing = Recurring::query()->where('public_id', $publicId)->first();
            if ($existing === null) {
                throw FinanceRefused::because('bill_missing');
            }
        }
        // Les mêmes vérifications qu'une dépense : catégorie, compte, répartition.
        $as = new ExpenseInput(ExpenseKind::Expense, $input->branchId, $input->accountId, $input->amount, categoryId: $input->categoryId, shares: $input->shares, direction: true);
        $category = $this->checks->category($as);
        $account = $input->accountId !== '' ? $this->checks->account($as) : null;
        $currency = $account !== null ? $account->currency : ($existing->currency ?? (string) $this->settings->get('organization.currency'));
        $amount = Amounts::parse($input->amount, $currency, 'amount');
        if (! $amount->isPositive()) {
            throw FinanceRefused::because('amount_zero', 'amount');
        }
        $label = Str::squish($input->label);
        if (mb_strlen($label) < RecordExpense::LABEL_MIN) {
            throw FinanceRefused::because('label', 'label');
        }
        if ($input->day < 1 || $input->day > Recurring::LAST_DAY || ($input->day > 28 && $input->day < Recurring::LAST_DAY)) {
            throw FinanceRefused::because('bill_day', 'day');
        }
        if (! in_array($input->everyMonths, Recurring::EVERY, true)) {
            throw FinanceRefused::because('bill_every', 'every');
        }
        $starts = $this->month($input->startsOn, 'starts') ?? ($existing->starts_on ?? CarbonImmutable::now($this->branches->timezone($input->branchId) ?? 'UTC')->startOfMonth());
        $ends = $this->month($input->endsOn, 'ends');
        if ($ends !== null && $ends->lessThan($starts)) {
            throw FinanceRefused::because('bill_ends', 'ends');
        }
        $shares = $this->checks->shares($as, $amount->amountMinor);
        $payee = mb_substr(Str::squish($input->payee), 0, RecordExpense::PAYEE_MAX);

        $values = [
            'branch_id' => $input->branchId,
            'account_id' => $account?->id,
            'category_id' => $category?->id,
            'label' => mb_substr($label, 0, RecordExpense::LABEL_MAX),
            'payee' => $payee === '' ? null : $payee,
            'amount_minor' => $amount->amountMinor,
            'currency' => $currency,
            'variable' => $input->variable,
            'every_months' => $input->everyMonths,
            'day' => $input->day,
            'starts_on' => $starts->toDateString(),
            'ends_on' => $ends?->toDateString(),
            'shares' => count($shares) > 1 ? array_map(fn (array $s): int => $s[0], $shares) : null,
        ];
        if ($existing !== null) {
            $existing->update($values);

            return $existing;
        }

        return Recurring::query()->create($values + ['created_by' => $input->by]);
    }

    private function month(string $typed, string $field): ?CarbonImmutable
    {
        if (trim($typed) === '') {
            return null;
        }
        try {
            $month = CarbonImmutable::createFromFormat('!Y-m', trim($typed));
        } catch (Throwable) {
            $month = null;
        }
        if (! $month instanceof CarbonImmutable) {
            throw FinanceRefused::because('date', $field);
        }

        return $month;
    }
}
