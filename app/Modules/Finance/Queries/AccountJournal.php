<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Le journal d'un compte, du plus récent au plus ancien, avec le solde après chaque ligne.
 */
final readonly class AccountJournal
{
    public function __construct(private Balances $balances) {}

    /**
     * @return array{rows: list<array{entry: LedgerEntry, amount: Money, after: Money, sortable: bool}>, more: bool, count: int}
     */
    public function of(Account $account, int $limit = 50): array
    {
        $entries = LedgerEntry::query()->where('account_id', $account->id)
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit($limit + 1)->get();
        $more = $entries->count() > $limit;
        $entries = $entries->take($limit);

        // Les lignes d'« À ranger » déjà rangées ne se proposent plus.
        $sorted = $account->unsorted
            ? LedgerEntry::query()->where('account_id', $account->id)->where('source_type', 'sort')->pluck('source_id')->all()
            : [];

        $after = $this->balances->of($account->id);
        $rows = [];
        foreach ($entries as $entry) {
            $rows[] = [
                'entry' => $entry,
                'amount' => $entry->amount(),
                'after' => Money::of($after, $account->currency),
                'sortable' => $account->unsorted && $entry->kind !== EntryKind::Sorted && ! in_array($entry->id, $sorted, true),
            ];
            $after -= $entry->amount_minor;
        }

        return ['rows' => $rows, 'more' => $more, 'count' => LedgerEntry::query()->where('account_id', $account->id)->count()];
    }

    /**
     * Parmi ces lignes, celles cochées comme retrouvées sur le relevé.
     *
     * @param  list<int>  $entryIds
     * @return list<int>
     */
    public function checked(array $entryIds): array
    {
        return array_values(array_map(intval(...), DB::table('finance_entry_checks')->whereIn('entry_id', $entryIds)->pluck('entry_id')->all()));
    }
}
