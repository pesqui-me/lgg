<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\Ledger;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Pose ou corrige le solde de départ d'un compte (direction) : l'argent qui s'y trouvait le jour où
 * NOGYM a commencé à le suivre. Une correction ajoute la différence, avec une trace ; rien n'est
 * réécrit. Un solde négatif (découvert) est accepté.
 */
final readonly class SetOpeningBalance
{
    public function __construct(private Balances $balances, private Ledger $ledger) {}

    public function handle(string $accountPublicId, string $amount, ?int $by = null): ?LedgerEntry
    {
        $account = Account::query()->where('public_id', $accountPublicId)->first();
        if ($account === null || $account->isSystem()) {
            throw FinanceRefused::because('account_missing');
        }
        $wanted = Amounts::parse($amount, $account->currency, 'opening', negative: true);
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
}
