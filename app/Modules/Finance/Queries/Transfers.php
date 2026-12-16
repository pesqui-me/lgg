<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\Transfer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Où en est un virement, lu dans le registre : arrivé s'il a sa ligne sur le compte d'arrivée,
 * annulé s'il a ses lignes inverses. Sinon, il est « en route ».
 */
final readonly class Transfers
{
    public const string SOURCE = 'transfer';

    public const string FEE = 'transfer_fee';

    public const string CANCEL = 'transfer_cancel';

    /** On annule un virement dans les 15 minutes ; après, on le corrige. */
    public const int CANCEL_MINUTES = 15;

    public function arrived(Transfer $transfer): bool
    {
        return LedgerEntry::query()->where('source_type', self::SOURCE)->where('source_id', $transfer->id)
            ->where('account_id', $transfer->to_account_id)->exists();
    }

    public function cancelled(Transfer $transfer): bool
    {
        return LedgerEntry::query()->where('source_type', self::CANCEL)
            ->whereIn('source_id', $this->entries($transfer)->modelKeys())->exists();
    }

    public function cancellable(Transfer $transfer, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return ! $this->cancelled($transfer) && $transfer->created_at->greaterThan($now->subMinutes(self::CANCEL_MINUTES));
    }

    /**
     * Les lignes d'origine du virement (départ, frais, arrivée).
     *
     * @return Collection<int, LedgerEntry>
     */
    public function entries(Transfer $transfer): Collection
    {
        return LedgerEntry::query()
            ->where(fn ($q) => $q->where('source_type', self::SOURCE)->orWhere('source_type', self::FEE))
            ->where('source_id', $transfer->id)->orderBy('id')->get();
    }

    /**
     * Les virements partis, ni arrivés ni annulés, dont l'un des comptes est dans la liste.
     *
     * @param  array<int, int>  $accountIds
     * @return Collection<int, Transfer>
     */
    public function inTransit(array $accountIds): Collection
    {
        $arrived = LedgerEntry::query()->where('source_type', self::SOURCE)
            ->whereColumn('ledger_entries.source_id', 'finance_transfers.id')
            ->whereColumn('ledger_entries.account_id', 'finance_transfers.to_account_id');
        $cancelled = LedgerEntry::query()->where('source_type', self::CANCEL)
            ->whereIn('source_id', LedgerEntry::query()->from('ledger_entries as orig')->select('orig.id')
                ->whereIn('orig.source_type', [self::SOURCE, self::FEE])
                ->whereColumn('orig.source_id', 'finance_transfers.id'));

        return Transfer::query()->with(['from', 'to'])
            ->where(fn ($q) => $q->whereIn('from_account_id', $accountIds)->orWhereIn('to_account_id', $accountIds))
            ->whereNotExists($arrived)
            ->whereNotExists($cancelled)
            ->orderBy('created_at')->get();
    }
}
