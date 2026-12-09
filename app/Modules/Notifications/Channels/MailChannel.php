<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use App\Modules\Identity\Data\StaffContact;
use App\Modules\Notifications\Data\RenderedMessage;
use App\Modules\Notifications\Mail\DigestMail;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Support\Notifications\Channel;
use Illuminate\Support\Facades\Mail;

final class MailChannel implements ChannelDriver
{
    public function channel(): Channel
    {
        return Channel::Mail;
    }

    public function canReach(StaffContact $recipient): bool
    {
        return filter_var($recipient->email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function send(StaffContact $recipient, RenderedMessage $message, ?string $locale): void
    {
        Mail::to($recipient->email, $recipient->name)
            ->locale($locale ?? (string) config('app.locale'))
            ->send(new NotificationMail($message));
    }

    public function sendDigest(StaffContact $recipient, array $messages, ?string $locale): void
    {
        Mail::to($recipient->email, $recipient->name)
            ->locale($locale ?? (string) config('app.locale'))
            ->send(new DigestMail($messages));
    }
}
