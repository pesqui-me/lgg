<?php

declare(strict_types=1);

return [
    'channels' => [
        'in_app' => 'In der App',
        'mail' => 'E-Mail',
        'push' => 'Push-Benachrichtigung',
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
    ],
    'importance' => [
        'info' => 'Information',
        'action' => 'Zu erledigen',
        'urgent' => 'Dringend',
    ],
    'timing' => [
        'immediate' => 'Sofort',
        'grouped' => 'Gebündelt',
        'daily_digest' => 'Abendübersicht',
    ],
    'digest' => [
        'subject' => 'Übersicht: :count Benachrichtigung(en)',
        'heading' => 'Ihre Übersicht',
    ],
    'errors' => [
        'unknown_rule' => 'Die Regel „:code“ existiert nicht.',
        'mandatory' => 'Die Regel „:code“ ist verpflichtend und kann nicht deaktiviert werden.',
        'fields' => 'Die Regel „:code“ kann so nicht geändert werden: :fields.',
    ],
];
