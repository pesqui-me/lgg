<?php

declare(strict_types=1);

namespace App\Modules\Sales\Mail;

use App\Modules\Sales\Data\Receipt;
use App\Support\I18n\Translate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Le reçu d'une vente au comptoir, envoyé au client : le détail et le lien du reçu en ligne. */
final class SaleReceiptMail extends Mailable
{
    public function __construct(public readonly Receipt $receipt) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Translate::text('sales::sales.receipt.mail.subject', [
            'reference' => $this->receipt->reference,
            'brand' => $this->receipt->layout->name,
        ], $this->receipt->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'sales::mail.receipt', with: ['r' => $this->receipt]);
    }
}
