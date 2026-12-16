<?php

declare(strict_types=1);

namespace App\Modules\Sales\Jobs;

use App\Modules\Sales\Actions\EmailSaleReceipt;
use App\Modules\Sales\Mail\SaleReceiptMail;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\ReceiptSheet;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Envoie le reçu d'une vente au client, dans la langue de la salle. */
final class SendSaleReceipt implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $saleId) {}

    public function handle(EmailSaleReceipt $email, ReceiptSheet $sheet): void
    {
        $sale = Sale::query()->withoutGlobalScope('branch')->find($this->saleId);
        if ($sale === null) {
            return;
        }
        $address = $email->address($sale);
        if ($address === null) {
            return;
        }
        $locale = $sheet->clientLocale($sale);
        $receipt = $sheet->for($sale, $locale);
        Mail::to($address)->locale($locale)->send(new SaleReceiptMail($receipt));
        $sale->forceFill(['receipt_emailed_at' => CarbonImmutable::now()])->save();
    }
}
