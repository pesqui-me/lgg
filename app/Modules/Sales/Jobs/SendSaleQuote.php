<?php

declare(strict_types=1);

namespace App\Modules\Sales\Jobs;

use App\Modules\Sales\Mail\SaleInvoiceMail;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Queries\Quotes;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Envoie un pro-forma à l'entreprise, dans la langue du pro-forma (même gabarit que la facture). */
final class SendSaleQuote implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $quoteId) {}

    public function handle(Quotes $quotes): void
    {
        $quote = SaleQuote::query()->withoutGlobalScope('branch')->find($this->quoteId);
        if ($quote === null || $quote->customer_email === null) {
            return;
        }
        Mail::to($quote->customer_email)->locale($quote->locale)->send(new SaleInvoiceMail($quotes->paper($quote)));
    }
}
