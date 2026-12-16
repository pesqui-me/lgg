<?php

declare(strict_types=1);

namespace App\Modules\Sales\Jobs;

use App\Modules\Sales\Mail\SaleInvoiceMail;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Queries\Invoices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Envoie une facture ou un avoir à la comptabilité de l'entreprise, dans la langue de la facture. */
final class SendSaleInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $invoiceId) {}

    public function handle(Invoices $invoices): void
    {
        $invoice = SaleInvoice::query()->withoutGlobalScope('branch')->find($this->invoiceId);
        if ($invoice === null || $invoice->customer_email === null) {
            return;
        }
        Mail::to($invoice->customer_email)->locale($invoice->locale)->send(new SaleInvoiceMail($invoices->paper($invoice)));
    }
}
