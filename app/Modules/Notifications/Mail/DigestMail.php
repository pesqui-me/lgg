<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Mail;

use App\Modules\Notifications\Data\RenderedMessage;
use App\Support\I18n\Translate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class DigestMail extends Mailable
{
    /**
     * @param  non-empty-list<RenderedMessage>  $messages
     */
    public function __construct(public readonly array $messages) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Translate::text('notifications::notifications.digest.subject', [
            'count' => count($this->messages),
        ]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'notifications::mail.digest',
            text: 'notifications::mail.digest-text',
            with: [
                'heading' => Translate::text('notifications::notifications.digest.heading'),
                'messages' => $this->messages,
            ],
        );
    }
}
