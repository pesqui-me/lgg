<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\Transfer;
use App\Modules\Finance\Queries\Transfers;
use App\Modules\Finance\Support\Ledger;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Annule un virement saisi par erreur, dans les 15 minutes (la personne qui l'a fait, ou la direction) :
 * chaque ligne reçoit sa ligne inverse. Après, l'erreur se corrige comme toute opération.
 */
final readonly class CancelTransfer
{
    public function __construct(private Ledger $ledger, private Transfers $transfers) {}

    /**
     * @return list<LedgerEntry> les lignes inverses
     */
    public function handle(string $transferPublicId, ?int $by = null, bool $direction = false): array
    {
        return DB::transaction(function () use ($transferPublicId, $by, $direction): array {
            $transfer = Transfer::query()->where('public_id', $transferPublicId)->lockForUpdate()->first();
            if ($transfer === null) {
                throw FinanceRefused::because('transfer_missing');
            }
            if (! $direction && $transfer->created_by !== $by) {
                throw FinanceRefused::because('transfer_not_yours');
            }
            if (! $this->transfers->cancellable($transfer)) {
                throw FinanceRefused::because($this->transfers->cancelled($transfer) ? 'transfer_cancelled' : 'transfer_too_late', '', ['minutes' => Transfers::CANCEL_MINUTES]);
            }
            $now = CarbonImmutable::now();
            $made = [];
            foreach ($this->transfers->entries($transfer)->load('account') as $entry) {
                $made[] = $this->ledger->post($entry->account, EntryKind::Reversal, -$entry->amount_minor, $entry->currency, $now, $entry->branch_id, [
                    'source_type' => Transfers::CANCEL, 'source_id' => $entry->id, 'by' => $by,
                    'label' => Translate::text('finance::finance.entries.cancelled', ['label' => (string) $entry->label]),
                ]);
            }

            return $made;
        });
    }
}
