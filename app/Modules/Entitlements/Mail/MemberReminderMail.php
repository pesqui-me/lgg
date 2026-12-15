<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Mail;

use App\Modules\Entitlements\Data\ReminderContent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Rappel automatique au client : fin d'abonnement, reprise après une pause, carnet presque fini. */
final class MemberReminderMail extends Mailable
{
    public function __construct(public readonly ReminderContent $content) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->content->subject);
    }

    public function content(): Content
    {
        return new Content(markdown: 'entitlements::mail.reminder', with: ['reminder' => $this->content]);
    }
}
