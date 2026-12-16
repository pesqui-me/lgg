<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\SafeCount;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\Ledger;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compter le coffre (gérant, direction) : on tape ce qu'on trouve ; un écart avec le solde de NOGYM
 * s'inscrit comme une ligne « écart au comptage », avec l'explication. Le solde redevient le réel.
 */
final readonly class CountSafe
{
    public function __construct(private Balances $balances, private Ledger $ledger) {}

    public function handle(string $accountPublicId, string $counted, string $note = '', ?int $by = null): SafeCount
    {
        $account = Account::query()->where('public_id', $accountPublicId)->first();
        if ($account === null || $account->isArchived() || $account->kind !== AccountKind::Safe) {
            throw FinanceRefused::because('not_a_safe');
        }
        $money = Amounts::parse($counted, $account->currency, 'counted', emptyIsZero: false);
        $note = mb_substr(Str::squish($note), 0, 255);

        return DB::transaction(function () use ($account, $money, $note, $by): SafeCount {
            Account::query()->whereKey($account->id)->lockForUpdate()->first();
            $expected = $this->balances->of($account->id);
            $gap = $money->amountMinor - $expected;
            $count = SafeCount::query()->create([
                'account_id' => $account->id,
                'counted_minor' => $money->amountMinor,
                'expected_minor' => $expected,
                'currency' => $account->currency,
                'note' => $note === '' ? null : $note,
                'created_by' => $by,
            ]);
            if ($gap !== 0) {
                $this->ledger->post($account, EntryKind::Count, $gap, $account->currency, CarbonImmutable::now(), $account->branch_id, [
                    'source_type' => 'safe_count', 'source_id' => $count->id, 'by' => $by,
                    'label' => Translate::text('finance::finance.entries.counted', ['amount' => $money->format(app()->getLocale()), 'expected' => Money::of($expected, $account->currency)->format(app()->getLocale())]),
                    'note' => $note === '' ? null : $note,
                ]);
            }

            return $count;
        });
    }
}
