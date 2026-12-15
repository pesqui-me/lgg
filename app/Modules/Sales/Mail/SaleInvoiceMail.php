<?php

declare(strict_types=1);

namespace App\Modules\Sales\Mail;

use App\Modules\Sales\Data\InvoicePaper;
use App\Support\I18n\Translate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Une facture (ou un avoir) envoyée à la comptabilité de l'entreprise : le détail et le lien en ligne. */
final class SaleInvoiceMail extends Mailable
{
    public function __construct(public readonly InvoicePaper $paper) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Translate::text('sales::sales.invoice.mail.subject_'.$this->paper->kind->value, [
            'reference' => $this->paper->reference,
            'brand' => $this->paper->issuer['name'],
        ], $this->paper->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'sales::mail.invoice', with: ['p' => $this->paper]);
    }
}
