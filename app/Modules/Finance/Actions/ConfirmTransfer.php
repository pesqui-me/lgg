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
 * « Arrivé » : l'argent parti est visible sur le compte d'arrivée (relevé, téléphone). Sa ligne
 * s'inscrit à ce moment, avec la date où on l'a vu arriver.
 */
final readonly class ConfirmTransfer
{
    public function __construct(private Ledger $ledger, private Transfers $transfers) {}

    public function handle(string $transferPublicId, ?int $by = null): LedgerEntry
    {
        return DB::transaction(function () use ($transferPublicId, $by): LedgerEntry {
            $transfer = Transfer::query()->with(['from', 'to'])->where('public_id', $transferPublicId)->lockForUpdate()->first();
            if ($transfer === null) {
                throw FinanceRefused::because('transfer_missing');
            }
            if ($this->transfers->cancelled($transfer)) {
                throw FinanceRefused::because('transfer_cancelled');
            }
            if ($this->transfers->arrived($transfer)) {
                throw FinanceRefused::because('transfer_arrived');
            }

            return $this->ledger->post($transfer->to, EntryKind::Transfer, $transfer->amount_minor, $transfer->currency, CarbonImmutable::now(),
                $transfer->from->branch_id ?? $transfer->to->branch_id, [
                    'source_type' => Transfers::SOURCE, 'source_id' => $transfer->id, 'note' => $transfer->note, 'by' => $by,
                    'label' => Translate::text('finance::finance.entries.from', ['account' => $transfer->from->title()]),
                ]);
        });
    }
}
