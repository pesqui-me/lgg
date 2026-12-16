<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Enums\InvoiceKind;
use App\Modules\Sales\Events\CreditNoteIssued;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Presenters\AmountInWords;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\Invoices;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * L'avoir qui annule une facture (le gérant, avec un motif) : mêmes lignes en négatif, numéro
 * d'avoir de la salle (CAL-A-2026-0001), envoyé à la même comptabilité. La facture reste, marquée
 * annulée ; une nouvelle facture peut être faite pour la vente.
 */
final readonly class CancelInvoice
{
    public const int REASON_MIN = 3;

    public const int REASON_MAX = 200;

    public function __construct(
        private Invoices $invoices,
        private BranchClock $clock,
        private DeliverInvoice $deliver,
    ) {}

    public function handle(SaleInvoice $invoice, string $reason, ?int $by): SaleInvoice
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', $reason));
        $length = mb_strlen($reason);
        if ($length < self::REASON_MIN || $length > self::REASON_MAX) {
            throw SaleRefused::because('invoice_reason', ['min' => self::REASON_MIN, 'max' => self::REASON_MAX]);
        }
        if ($invoice->isCredit()) {
            throw SaleRefused::because('invoice_not_invoice');
        }

        $credit = DB::transaction(function () use ($invoice, $reason, $by): SaleInvoice {
            $locked = SaleInvoice::query()->withoutGlobalScope('branch')->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $done = SaleInvoice::query()->withoutGlobalScope('branch')->where('cancels_id', $locked->id)->first();
            if ($done !== null) {
                throw SaleRefused::because('invoice_already_cancelled', ['reference' => $this->invoices->reference($done)]);
            }
            $year = CarbonImmutable::now($this->clock->timezone($locked->branch_id))->year;

            return SaleInvoice::query()->create([
                'branch_id' => $locked->branch_id,
                'sale_id' => $locked->sale_id,
                'kind' => InvoiceKind::Credit,
                'year' => $year,
                'number' => IssueInvoice::next($locked->branch_id, InvoiceKind::Credit, $year),
                'cancels_id' => $locked->id,
                'customer_name' => $locked->customer_name,
                'customer_tax_id' => $locked->customer_tax_id,
                'customer_address' => $locked->customer_address,
                'customer_email' => $locked->customer_email,
                'beneficiary' => $locked->beneficiary,
                'lines' => array_map(fn (array $line): array => [...$line, 'amount_minor' => -$line['amount_minor']], $locked->lines),
                'total_minor' => -$locked->total_minor,
                'currency' => $locked->currency,
                'words' => AmountInWords::sentence(Money::of($locked->total_minor, $locked->currency), $locked->locale, 'sales::sales.invoice.credit_words'),
                'payment_note' => null,
                'issuer' => $this->invoices->issuer($locked->branch_id, $locked->locale),
                'reason' => $reason,
                'locale' => $locked->locale,
                'created_by' => $by,
            ]);
        });
        $this->deliver->handle($credit);
        $amount = Money::of($invoice->total_minor, $invoice->currency);
        CreditNoteIssued::dispatch(
            $credit->branch_id,
            $this->invoices->reference($credit),
            $this->invoices->reference($invoice),
            $credit->customer_name,
            $amount->format((string) config('app.locale')),
            $amount->amountMinor,
            $reason,
            route('sales.invoice', $credit->public_id, false),
            $by,
        );

        return $credit;
    }
}
