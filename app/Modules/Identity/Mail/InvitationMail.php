<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use App\Modules\Organization\Contracts\Branding;
use App\Support\I18n\Translate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class InvitationMail extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $url,
        public readonly bool $reset = false,
    ) {}

    private function key(string $name): string
    {
        return 'identity::auth.'.($this->reset ? 'reset' : 'invitation').'.'.$name;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: Translate::text($this->key('mail_subject'), ['app' => app(Branding::class)->current()->name]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'identity::mail.invitation',
            text: 'identity::mail.invitation-text',
            with: [
                'body' => Translate::text($this->key('mail_body'), ['name' => $this->name, 'app' => app(Branding::class)->current()->name]),
                'button' => Translate::text($this->key('mail_button')),
                'url' => $this->url,
            ],
        );
    }
}
