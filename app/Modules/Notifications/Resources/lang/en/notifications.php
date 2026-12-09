<?php

declare(strict_types=1);

return [
    'channels' => [
        'in_app' => 'In the app',
        'mail' => 'Email',
        'push' => 'Push notification',
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
    ],
    'importance' => [
        'info' => 'Information',
        'action' => 'To do',
        'urgent' => 'Urgent',
    ],
    'timing' => [
        'immediate' => 'Immediately',
        'grouped' => 'Grouped',
        'daily_digest' => 'Evening summary',
    ],
    'digest' => [
        'subject' => 'Summary: :count notification(s)',
        'heading' => 'Your summary',
    ],
    'errors' => [
        'unknown_rule' => 'The rule ":code" does not exist.',
        'mandatory' => 'The rule ":code" is mandatory and cannot be turned off.',
        'fields' => 'The rule ":code" cannot be changed this way: :fields.',
    ],
];
