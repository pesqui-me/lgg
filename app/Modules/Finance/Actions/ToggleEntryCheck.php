<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\LedgerEntry;
use Illuminate\Support\Facades\DB;

/**
 * Coche (ou décoche) une opération retrouvée sur le relevé. Le pointage ne touche pas à l'argent :
 * il se retire librement. Seulement sur un compte que la personne voit. Renvoie l'état après.
 */
final readonly class ToggleEntryCheck
{
    /**
     * @param  list<int>  $accountIds  les comptes que la personne voit
     */
    public function handle(int $entryId, array $accountIds, ?int $by = null): bool
    {
        $entry = LedgerEntry::query()->withoutGlobalScopes()->find($entryId);
        if ($entry === null || ! in_array($entry->account_id, $accountIds, true)) {
            throw FinanceRefused::because('entry_missing');
        }
        $deleted = DB::table('finance_entry_checks')->where('entry_id', $entry->id)->delete();
        if ($deleted > 0) {
            return false;
        }
        DB::table('finance_entry_checks')->insertOrIgnore(['entry_id' => $entry->id, 'created_by' => $by, 'created_at' => now()]);

        return true;
    }
}
