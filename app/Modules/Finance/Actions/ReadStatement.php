<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\ExpenseInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Enums\ExpenseKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Statement;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Note le solde lu sur le téléphone (Mobile Money) ou sur le relevé (banque, service en ligne) et le
 * compare à NOGYM. L'écart se laisse tel quel (on le retrouvera), se note en frais (le relevé montre
 * moins : souvent des frais de retrait) ou s'inscrit tel quel comme une ligne « écart au relevé ».
 */
final readonly class ReadStatement
{
    public const array SETTLE = ['', Statement::FEE, Statement::ADJUST];

    public function __construct(private Balances $balances, private Ledger $ledger, private RecordExpense $record, private Branches $branches) {}

    public function handle(string $accountPublicId, string $typed, string $settle = '', string $note = '', ?int $by = null, bool $direction = false): Statement
    {
        $account = Account::query()->where('public_id', $accountPublicId)->first();
        if ($account === null || $account->isArchived() || $account->unsorted || in_array($account->kind, [AccountKind::Safe, AccountKind::Hand], true)) {
            throw FinanceRefused::because('statement_account');
        }
        if (! in_array($settle, self::SETTLE, true)) {
            throw FinanceRefused::because('statement_settle');
        }
        $money = Amounts::parse($typed, $account->currency, 'statement', negative: true, emptyIsZero: false);
        $note = mb_substr(Str::squish($note), 0, 255);

        return DB::transaction(function () use ($account, $money, $settle, $note, $by, $direction): Statement {
            Account::query()->whereKey($account->id)->lockForUpdate()->first();
            $expected = $this->balances->of($account->id);
            $gap = $money->amountMinor - $expected;
            if ($settle === Statement::FEE && $gap >= 0) {
                throw FinanceRefused::because('statement_no_fee');
            }
            $statement = Statement::query()->create([
                'account_id' => $account->id,
                'balance_minor' => $money->amountMinor,
                'expected_minor' => $expected,
                'currency' => $account->currency,
                'settled' => $gap !== 0 && $settle !== '' ? $settle : null,
                'note' => $note === '' ? null : $note,
                'created_by' => $by,
            ]);
            $locale = app()->getLocale();
            if ($gap !== 0 && $settle === Statement::FEE) {
                $category = Category::query()->where('key', 'bank_fees')->first();
                $this->record->handle(new ExpenseInput(
                    kind: ExpenseKind::Expense,
                    branchId: $account->branch_id ?? ($this->branches->activeIds()[0] ?? 0),
                    accountId: $account->public_id,
                    amount: Money::of(-$gap, $account->currency)->toDecimalString(),
                    categoryId: $category->public_id ?? '',
                    label: Translate::text('finance::finance.statement.fee_label', ['account' => $account->title()]),
                    note: $note,
                    by: $by,
                    direction: $direction,
                ));
            } elseif ($gap !== 0 && $settle === Statement::ADJUST) {
                $this->ledger->post($account, EntryKind::Count, $gap, $account->currency, CarbonImmutable::now(), $account->branch_id, [
                    'source_type' => 'statement', 'source_id' => $statement->id, 'by' => $by,
                    'label' => Translate::text('finance::finance.statement.adjust_label', ['amount' => $money->format($locale), 'expected' => Money::of($expected, $account->currency)->format($locale)]),
                    'note' => $note === '' ? null : $note,
                ]);
            }

            return $statement;
        });
    }
}
