<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Support\Ledger;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Pose ou corrige le solde de départ d'un compte (direction) : l'argent qui s'y trouvait le jour où
 * NOGYM a commencé à le suivre. Une correction ajoute la différence, avec une trace ; rien n'est
 * réécrit. Un solde négatif (découvert) est accepté.
 */
final readonly class SetOpeningBalance
{
    public const int MAX = 100_000_000_000;

    public function __construct(private Balances $balances, private Ledger $ledger) {}

    public function handle(string $accountPublicId, string $amount, ?int $by = null): ?LedgerEntry
    {
        $account = Account::query()->where('public_id', $accountPublicId)->first();
        if ($account === null || $account->unsorted) {
            throw FinanceRefused::because('account_missing');
        }
        $wanted = $this->parse($amount, $account->currency);
        $current = $this->balances->opening($account->id);
        $difference = $wanted->amountMinor - $current;
        if ($difference === 0) {
            return null;
        }
        $first = ! LedgerEntry::query()->where('account_id', $account->id)->where('kind', EntryKind::Opening)->exists();

        return $this->ledger->post($account, EntryKind::Opening, $difference, $account->currency, CarbonImmutable::now(), $account->branch_id, [
            'source_type' => null,
            'note' => $first ? null : Translate::text('finance::finance.entries.opening_fixed', [
                'from' => Money::of($current, $account->currency)->format(app()->getLocale()),
                'to' => $wanted->format(app()->getLocale()),
            ]),
            'by' => $by,
        ]);
    }

    private function parse(string $typed, string $currency): Money
    {
        $value = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($typed));
        $value = str_replace("\u{2212}", '-', $value);
        if ($value === '') {
            $value = '0';
        }
        try {
            $money = Money::fromDecimal($value, $currency);
        } catch (Throwable) {
            throw FinanceRefused::because('amount', 'opening');
        }
        if (abs($money->amountMinor) > self::MAX) {
            throw FinanceRefused::because('amount', 'opening');
        }

        return $money;
    }
}
