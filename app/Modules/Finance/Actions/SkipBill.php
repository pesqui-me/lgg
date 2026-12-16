<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\Bill;
use App\Modules\Finance\Events\ApprovalClosed;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Models\RecurringSkip;
use App\Modules\Finance\Queries\Bills;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Saute une échéance (« pas ce mois-ci » : loyer payé d'avance, internet coupé…), ou la reprend. Rien
 * ne bouge sur les comptes ; une échéance payée ou demandée ne se saute pas.
 */
final readonly class SkipBill
{
    public function __construct(private Bills $bills) {}

    public function handle(string $publicId, string $month, ?int $by = null, string $note = '', bool $skip = true): void
    {
        $recurring = Recurring::query()->where('public_id', $publicId)->first();
        try {
            $first = CarbonImmutable::createFromFormat('!Y-m', $month);
        } catch (Throwable) {
            $first = null;
        }
        if ($recurring === null || ! $first instanceof CarbonImmutable || ! $recurring->dueIn($first)) {
            throw FinanceRefused::because('bill_missing');
        }
        $bill = $this->bills->bills(collect([$recurring]), $first)->first();
        if (! $skip) {
            RecurringSkip::query()->where('recurring_id', $recurring->id)->whereDate('month', $first->toDateString())->delete();

            return;
        }
        if ($bill === null || ! $bill->open()) {
            throw FinanceRefused::because($bill?->state === Bill::SKIPPED ? 'bill_skipped' : 'bill_done');
        }
        try {
            RecurringSkip::query()->create([
                'recurring_id' => $recurring->id,
                'month' => $first->toDateString(),
                'note' => ($n = mb_substr(Str::squish($note), 0, 255)) === '' ? null : $n,
                'created_by' => $by,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw FinanceRefused::because('bill_skipped');
        }
        ApprovalClosed::dispatch('bill', $bill->key());
    }
}
