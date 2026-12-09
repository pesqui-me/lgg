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
    'bell' => [
        'label' => '{0} Benachrichtigungen|{1} Benachrichtigungen: 1 ungelesen|[2,*] Benachrichtigungen: :count ungelesen',
    ],
    'inbox' => [
        'title' => 'Benachrichtigungen',
        'mark_all' => 'Alle als gelesen markieren',
        'mark_read' => 'Als gelesen markieren',
        'see_all' => 'Alle Benachrichtigungen anzeigen',
        'tab_all' => 'Alle',
        'tab_todo' => 'Zu erledigen (:count)',
        'open_action' => 'Zu erledigen',
        'empty' => 'Noch keine Benachrichtigungen.',
        'empty_todo' => 'Nichts zu erledigen. Alles auf dem neuesten Stand.',
    ],
];
