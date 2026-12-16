<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\TransferInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Transfer;
use App\Modules\Finance\Queries\Transfers;
use App\Modules\Finance\Support\Amounts;
use App\Modules\Finance\Support\Ledger;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fait passer de l'argent d'un compte à un autre : un dépôt de l'« en main » au coffre ou à la banque,
 * un versement du coffre à la banque, un retrait MoMo. Les frais se notent à part, sur le compte de
 * départ. « Pas encore arrivé » : seul le départ s'inscrit ; l'arrivée se marque plus tard. Un solde
 * qui devient négatif est signalé à l'écran, jamais refusé.
 */
final readonly class TransferMoney
{
    public const int MAX_NOTE = 255;

    public function __construct(private Ledger $ledger) {}

    public function handle(TransferInput $input): Transfer
    {
        $from = $this->account($input->fromAccountId, 'from');
        $to = $this->account($input->toAccountId, 'to');
        if ($from->id === $to->id) {
            throw FinanceRefused::because('same_account', 'to');
        }
        if ($to->kind === AccountKind::Hand || $to->unsorted) {
            throw FinanceRefused::because('to_system', 'to');
        }
        if ($from->unsorted) {
            throw FinanceRefused::because('from_unsorted', 'from');
        }
        if ($from->kind === AccountKind::Hand && ! $input->direction && $from->holder_id !== $input->by) {
            throw FinanceRefused::because('not_your_hand', 'from');
        }
        if ($from->currency !== $to->currency) {
            throw FinanceRefused::because('currency', 'to');
        }
        $amount = Amounts::parse($input->amount, $from->currency, 'amount');
        if (! $amount->isPositive()) {
            throw FinanceRefused::because('amount_zero', 'amount');
        }
        $fee = Amounts::parse($input->fee, $from->currency, 'fee');
        $note = mb_substr(Str::squish($input->note), 0, self::MAX_NOTE);
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($input, $from, $to, $amount, $fee, $note, $now): Transfer {
            $transfer = Transfer::query()->create([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount_minor' => $amount->amountMinor,
                'fee_minor' => $fee->amountMinor,
                'currency' => $from->currency,
                'note' => $note === '' ? null : $note,
                'created_by' => $input->by,
            ]);
            $base = ['source_type' => Transfers::SOURCE, 'source_id' => $transfer->id, 'note' => $note === '' ? null : $note, 'by' => $input->by];
            $this->ledger->post($from, EntryKind::Transfer, -$amount->amountMinor, $from->currency, $now, $from->branch_id ?? $to->branch_id,
                $base + ['label' => Translate::text('finance::finance.entries.to', ['account' => $to->title()])]);
            if ($fee->isPositive()) {
                $this->ledger->post($from, EntryKind::Fee, -$fee->amountMinor, $from->currency, $now, $from->branch_id ?? $to->branch_id,
                    ['source_type' => Transfers::FEE, 'source_id' => $transfer->id, 'by' => $input->by,
                        'label' => Translate::text('finance::finance.entries.fee_for', ['account' => $to->title()])]);
            }
            if (! $input->inTransit) {
                $this->ledger->post($to, EntryKind::Transfer, $amount->amountMinor, $to->currency, $now, $from->branch_id ?? $to->branch_id,
                    $base + ['label' => Translate::text('finance::finance.entries.from', ['account' => $from->title()])]);
            }

            return $transfer;
        });
    }

    private function account(string $publicId, string $field): Account
    {
        $account = Account::query()->where('public_id', $publicId)->first();
        if ($account === null || $account->isArchived()) {
            throw FinanceRefused::because('account_missing', $field);
        }

        return $account;
    }
}
