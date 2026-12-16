<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Sales\Events\CashHandedOver;
use App\Support\I18n\Translate;
use Illuminate\Support\Facades\DB;

/**
 * Les espèces remises à la fermeture d'une caisse : elles sont « en main » de la personne qui les a
 * reçues jusqu'à ce qu'elle les dépose. Si la salle le règle ainsi et qu'elle a un seul coffre, elles
 * vont directement au coffre.
 */
final readonly class PostCashHandover
{
    public const string SOURCE = 'cash_closing';

    public function __construct(
        private Ledger $ledger,
        private FinanceRules $rules,
        private StaffDirectory $staff,
    ) {}

    public function handle(CashHandedOver $handover): ?LedgerEntry
    {
        if ($handover->amountMinor <= 0) {
            return null;
        }

        return DB::transaction(function () use ($handover): ?LedgerEntry {
            if ($this->ledger->alreadyPosted(self::SOURCE, $handover->closingId)) {
                return null;
            }
            $account = $this->safe($handover->branchId)
                ?? $this->ledger->hand($handover->branchId, $handover->holderId, $this->staff->names([$handover->holderId])[$handover->holderId] ?? '');

            return $this->ledger->post($account, EntryKind::Handover, $handover->amountMinor, $handover->currency, $handover->at, $handover->branchId, [
                'source_type' => self::SOURCE,
                'source_id' => $handover->closingId,
                'label' => Translate::text('finance::finance.entries.closing', ['cashier' => $handover->cashier]),
                'by' => $handover->by,
            ]);
        });
    }

    /** Le coffre de la salle, si la règle « tout au coffre » est choisie et qu'il n'y en a qu'un. */
    private function safe(int $branchId): ?Account
    {
        if (! $this->rules->cashToSafe($branchId)) {
            return null;
        }
        $safes = Account::query()->where('branch_id', $branchId)->where('kind', AccountKind::Safe)->whereNull('archived_at')->get();

        return $safes->count() === 1 ? $safes->first() : null;
    }
}
