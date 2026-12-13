<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use App\Modules\Organization\Contracts\Branding;
use App\Support\I18n\Translate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class LoginCodeMail extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Translate::text('identity::auth.code.mail_subject', [
            'code' => $this->code,
            'app' => app(Branding::class)->current()->name,
        ]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'identity::mail.login-code',
            text: 'identity::mail.login-code-text',
            with: [
                'intro' => Translate::text('identity::auth.code.mail_intro', ['name' => $this->name, 'app' => app(Branding::class)->current()->name]),
                'code' => $this->code,
                'validity' => Translate::text('identity::auth.code.mail_validity', ['minutes' => $this->minutes]),
                'warning' => Translate::text('identity::auth.code.mail_warning'),
            ],
        );
    }
}
