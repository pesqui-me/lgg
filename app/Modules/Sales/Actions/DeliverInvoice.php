<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Jobs\NormalizeSaleInvoice;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Queries\Emecef;

/**
 * Ce qui suit l'émission d'une facture ou d'un avoir : sans e-MECeF, l'e-mail à la comptabilité ;
 * avec, d'abord la normalisation par la DGI (file d'attente), puis l'e-mail avec le QR code.
 */
final readonly class DeliverInvoice
{
    public function __construct(
        private Emecef $emecef,
        private EmailInvoice $email,
    ) {}

    public function handle(SaleInvoice $invoice): void
    {
        if ($this->emecef->enabled($invoice->branch_id)) {
            NormalizeSaleInvoice::dispatch($invoice->id)->afterCommit();

            return;
        }
        $this->email->handle($invoice);
    }
}
