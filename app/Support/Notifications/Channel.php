<?php

declare(strict_types=1);

namespace App\Support\Notifications;

enum Channel: string
{
    case InApp = 'in_app';
    case Mail = 'mail';
    case Push = 'push';
    case WhatsApp = 'whatsapp';
    case Sms = 'sms';
}
