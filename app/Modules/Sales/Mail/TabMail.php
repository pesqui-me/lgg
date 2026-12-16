<?php

declare(strict_types=1);

namespace App\Modules\Sales\Mail;

use App\Modules\Sales\Data\Receipt;
use App\Support\I18n\Translate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * L'ardoise du client par e-mail : après un règlement (ce qui est reçu, ce qui reste), ou en
 * rappel quand elle est ouverte depuis un moment. Le détail et le lien de l'ardoise en ligne.
 */
final class TabMail extends Mailable
{
    /**
     * @param  'paid'|'reminder'  $kind
     */
    public function __construct(
        public readonly Receipt $statement,
        public readonly string $kind,
        public readonly string $firstName,
        public readonly ?string $paid,
        public readonly string $due,
    ) {}

    public function envelope(): Envelope
    {
        $settled = $this->statement->rest === '';
        $key = match (true) {
            $this->kind === 'reminder' => 'sales::sales.tab.mail.reminder_subject',
            $settled => 'sales::sales.tab.mail.settled_subject',
            default => 'sales::sales.tab.mail.paid_subject',
        };

        return new Envelope(subject: Translate::text($key, [
            'brand' => $this->statement->layout->name,
            'amount' => $this->paid ?? '',
            'due' => $this->due,
        ], $this->statement->locale));
    }

    public function content(): Content
    {
        return new Content(markdown: 'sales::mail.tab', with: [
            'r' => $this->statement,
            'kind' => $this->kind,
            'firstName' => $this->firstName,
            'paid' => $this->paid,
            'due' => $this->due,
            'settled' => $this->statement->rest === '',
        ]);
    }
}
