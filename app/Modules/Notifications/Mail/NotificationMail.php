<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Mail;

use App\Modules\Notifications\Data\RenderedMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class NotificationMail extends Mailable
{
    public function __construct(public readonly RenderedMessage $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->message->title);
    }

    public function content(): Content
    {
        return new Content(
            view: 'notifications::mail.notification',
            text: 'notifications::mail.notification-text',
            with: ['title' => $this->message->title, 'body' => $this->message->body],
        );
    }
}
