<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Modules\Sales\Actions\EmailSaleReceipt;
use App\Modules\Sales\Events\SaleRecorded;
use App\Modules\Sales\Models\Sale;

/** Une vente enregistrée : son reçu part par e-mail au client, si la salle l'a réglé. */
final readonly class EmailReceiptOnSale
{
    public function __construct(private EmailSaleReceipt $email) {}

    public function handle(SaleRecorded $event): void
    {
        $sale = Sale::query()->withoutGlobalScope('branch')->find($event->saleId);
        if ($sale !== null) {
            $this->email->handle($sale);
        }
    }
}
