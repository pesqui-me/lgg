<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use App\Support\I18n\Translate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class InvitationMail extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Translate::text('identity::auth.invitation.mail_subject', ['app' => (string) config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'identity::mail.invitation',
            text: 'identity::mail.invitation-text',
            with: [
                'body' => Translate::text('identity::auth.invitation.mail_body', ['name' => $this->name, 'app' => (string) config('app.name')]),
                'button' => Translate::text('identity::auth.invitation.mail_button'),
                'url' => $this->url,
            ],
        );
    }
}
