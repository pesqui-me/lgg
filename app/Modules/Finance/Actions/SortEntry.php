<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Support\Ledger;
use App\Support\I18n\Translate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Range une opération qui attendait dans « À ranger » sur son vrai compte (direction). Deux lignes
 * reliées : elle sort de « À ranger » et entre sur le compte, à la date d'origine. Rien n'est effacé.
 */
final readonly class SortEntry
{
    public const string SOURCE = 'sort';

    public function __construct(private Ledger $ledger) {}

    public function handle(int $entryId, string $accountPublicId, ?int $by = null): LedgerEntry
    {
        return DB::transaction(function () use ($entryId, $accountPublicId, $by): LedgerEntry {
            $entry = LedgerEntry::query()->with('account')->lockForUpdate()->find($entryId);
            if ($entry === null || ! $entry->account->unsorted || $entry->kind === EntryKind::Sorted) {
                throw FinanceRefused::because('not_unsorted');
            }
            if ($this->ledger->alreadyPosted(self::SOURCE, $entry->id)) {
                throw FinanceRefused::because('already_sorted');
            }
            $target = Account::query()->where('public_id', $accountPublicId)->first();
            if ($target === null || $target->isSystem() || $target->isArchived()) {
                throw FinanceRefused::because('account_missing');
            }
            if ($target->branch_id !== null && $target->branch_id !== $entry->branch_id) {
                throw FinanceRefused::because('route_other_branch', 'route', ['account' => $target->title()]);
            }
            $group = (string) Str::ulid();
            $this->ledger->post($entry->account, EntryKind::Sorted, -$entry->amount_minor, $entry->currency, $entry->occurred_at, $entry->branch_id, [
                'source_type' => self::SOURCE, 'source_id' => $entry->id, 'label' => $entry->label,
                'note' => Translate::text('finance::finance.entries.sorted_to', ['account' => $target->title()]),
                'group' => $group, 'by' => $by,
            ]);

            return $this->ledger->post($target, $entry->kind, $entry->amount_minor, $entry->currency, $entry->occurred_at, $entry->branch_id, [
                'source_type' => self::SOURCE, 'source_id' => $entry->id, 'label' => $entry->label,
                'note' => Translate::text('finance::finance.entries.sorted_from', ['note' => (string) $entry->note]),
                'group' => $group, 'by' => $by,
            ]);
        });
    }
}
