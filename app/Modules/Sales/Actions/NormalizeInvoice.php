<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Sales\Enums\NormalizationStatus;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\EmecefFailed;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\EmecefAccount;
use App\Modules\Sales\Models\InvoiceNormalization;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Queries\Emecef;
use App\Modules\Sales\Support\EmecefClient;
use App\Support\I18n\Translate;

/**
 * Passe une facture (ou un avoir) par l'e-MECeF de la DGI : la facture est déposée en attente, puis
 * confirmée ; la DGI rend le code MECeF/DGI, le QR code et les compteurs, imprimés sur la facture.
 * Les lignes partent à leur prix payé (la remise répartie sur les lignes, prix d'origine à côté).
 * Un refus ou une coupure est noté, la facture reste telle quelle et on peut réessayer.
 */
final readonly class NormalizeInvoice
{
    public const int NAME_MAX = 100;

    public function __construct(
        private Emecef $emecef,
        private EmecefClient $client,
        private StaffDirectory $staff,
    ) {}

    /**
     * @throws SaleRefused
     */
    public function handle(SaleInvoice $invoice): InvoiceNormalization
    {
        $account = $this->emecef->account($invoice->branch_id);
        if ($account === null || ! $account->enabled) {
            throw SaleRefused::because('emecef_off');
        }
        $done = $this->emecef->confirmed($invoice);
        if ($done !== null) {
            return $done;
        }
        $reference = null;
        if ($invoice->isCredit()) {
            $original = $invoice->cancels;
            $reference = $original !== null ? $this->emecef->confirmed($original)?->code : null;
            if ($reference === null) {
                return $this->note($invoice, $account, NormalizationStatus::Skipped, error: ['skipped', Translate::text('sales::sales.emecef.errors.original_not_normalized')]);
            }
        }
        if ($invoice->currency !== 'XOF') {
            return $this->note($invoice, $account, NormalizationStatus::Skipped, error: ['currency', Translate::text('sales::sales.emecef.errors.currency')]);
        }

        $uid = null;
        try {
            $pending = $this->client->submit($account, $this->payload($invoice, $account, $reference));
            $uid = is_string($pending['uid'] ?? null) ? $pending['uid'] : null;
            if ($uid === null) {
                throw new EmecefFailed('uid', Translate::text('sales::sales.emecef.errors.refused'));
            }
            $security = $this->client->finalize($account, $uid, 'confirm');
        } catch (EmecefFailed $e) {
            if ($uid !== null) {
                try {
                    $this->client->finalize($account, $uid, 'cancel');
                } catch (EmecefFailed) {
                    // La DGI annule d'elle-même une facture restée en attente.
                }
            }

            return $this->note($invoice, $account, NormalizationStatus::Failed, $uid, error: [$e->errorCode, $e->getMessage()]);
        }

        return $this->note($invoice, $account, NormalizationStatus::Confirmed, $uid, $security, is_numeric($pending['total'] ?? null) ? (int) $pending['total'] : null);
    }

    /**
     * La facture telle que l'e-MECeF l'attend.
     *
     * @return array<string, mixed>
     */
    public function payload(SaleInvoice $invoice, EmecefAccount $account, ?string $reference = null): array
    {
        $sign = $invoice->isCredit() ? -1 : 1;
        $positive = [];
        $discount = 0;
        $discountLabel = '';
        foreach ($invoice->lines as $line) {
            $amount = $line['amount_minor'] * $sign;
            if ($amount > 0) {
                $positive[] = ['name' => $this->name($line['label'], $line['detail']), 'amount' => $amount];
            } elseif ($amount < 0) {
                $discount += -$amount;
                $discountLabel = $discountLabel === '' ? $line['label'] : $discountLabel;
            }
        }
        $gross = array_sum(array_column($positive, 'amount'));
        $items = [];
        $left = $discount;
        foreach ($positive as $i => $line) {
            $cut = $i === array_key_last($positive) ? $left : intdiv($discount * $line['amount'], max(1, $gross));
            $left -= $cut;
            $item = ['name' => $line['name'], 'price' => $line['amount'] - $cut, 'quantity' => 1, 'taxGroup' => $account->tax_group->value];
            if ($cut > 0) {
                $item['originalPrice'] = $line['amount'];
                $item['priceModification'] = mb_substr($discountLabel, 0, 60);
            }
            $items[] = $item;
        }

        $total = abs($invoice->total_minor);
        $client = array_filter([
            'name' => $invoice->customer_name,
            'ifu' => $invoice->customer_tax_id !== null && preg_match('/^\d{13}$/', $invoice->customer_tax_id) === 1 ? $invoice->customer_tax_id : null,
            'address' => $invoice->customer_address,
            'contact' => $invoice->customer_email,
        ], fn (?string $v): bool => $v !== null && $v !== '');
        $operator = $invoice->created_by !== null ? ($this->staff->names([$invoice->created_by])[$invoice->created_by] ?? '') : '';

        return array_filter([
            'ifu' => $account->ifu,
            'type' => $invoice->isCredit() ? 'FA' : 'FV',
            'items' => $items,
            'client' => $client,
            'operator' => ['id' => (string) ($invoice->created_by ?? ''), 'name' => $operator !== '' ? mb_substr($operator, 0, 60) : 'NOGYM'],
            'payment' => $this->payments($invoice, $total),
            'reference' => $reference,
        ], fn (mixed $v): bool => $v !== null && $v !== []);
    }

    /**
     * Les moyens de paiement de la vente, ramenés au total de la facture ; le reste dû : à crédit.
     *
     * @return list<array{name: string, amount: int}>
     */
    private function payments(SaleInvoice $invoice, int $total): array
    {
        $paid = [];
        foreach (SalePayment::query()->withoutGlobalScope('branch')->where('sale_id', $invoice->sale_id)->get() as $payment) {
            $name = match ($payment->method) {
                PaymentMethod::Cash => 'ESPECES',
                PaymentMethod::MobileMoney, PaymentMethod::Online => 'MOBILEMONEY',
                PaymentMethod::Card => 'CARTEBANCAIRE',
                PaymentMethod::Transfer => 'VIREMENT',
            };
            $paid[$name] = ($paid[$name] ?? 0) + $payment->amount_minor;
        }
        $sum = array_sum($paid);
        $out = [];
        $left = $total;
        if ($sum >= $total) {
            $last = array_key_last($paid);
            foreach ($paid as $name => $part) {
                $amount = $name === $last ? $left : intdiv($total * $part, max(1, $sum));
                $left -= $amount;
                if ($amount > 0) {
                    $out[] = ['name' => $name, 'amount' => $amount];
                }
            }

            return $out;
        }
        foreach ($paid as $name => $amount) {
            if ($amount > 0) {
                $out[] = ['name' => $name, 'amount' => $amount];
            }
        }
        $out[] = ['name' => 'CREDIT', 'amount' => $total - $sum];

        return $out;
    }

    /**
     * @param  list<string>  $detail
     */
    private function name(string $label, array $detail): string
    {
        return mb_substr(trim($label.($detail !== [] ? ' ('.implode(', ', $detail).')' : '')), 0, self::NAME_MAX);
    }

    /**
     * @param  array<string, mixed>  $security
     * @param  array{0: string, 1: string}|null  $error
     */
    private function note(SaleInvoice $invoice, EmecefAccount $account, NormalizationStatus $status, ?string $uid = null, array $security = [], ?int $total = null, ?array $error = null): InvoiceNormalization
    {
        $text = fn (string $key, int $max): ?string => is_scalar($security[$key] ?? null) ? mb_substr((string) $security[$key], 0, $max) : null;

        return InvoiceNormalization::query()->create([
            'invoice_id' => $invoice->id,
            'branch_id' => $invoice->branch_id,
            'status' => $status,
            'mode' => $account->mode,
            'uid' => $uid,
            'code' => $text('codeMECeFDGI', 64),
            'qr_code' => $text('qrCode', 2000),
            'counters' => $text('counters', 64),
            'nim' => $text('nim', 20) ?? $account->nim,
            'certified_at' => $text('dateTime', 40),
            'total_minor' => $total,
            'error_code' => $error !== null ? mb_substr($error[0], 0, 40) : null,
            'error_text' => $error !== null ? mb_substr($error[1], 0, 300) : null,
        ]);
    }
}
