<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Jobs\SendSaleInvoice;
use App\Modules\Sales\Models\SaleInvoice;

/**
 * Envoie une facture (ou un avoir) à l'e-mail de la comptabilité de l'entreprise, dans la minute
 * (file d'attente), une fois l'émission enregistrée : à l'émission, puis à la demande.
 */
final readonly class EmailInvoice
{
    /** @return string|null l'adresse, si la facture part */
    public function handle(SaleInvoice $invoice): ?string
    {
        $email = $invoice->customer_email;
        if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        SendSaleInvoice::dispatch($invoice->id)->afterCommit();

        return $email;
    }
}
