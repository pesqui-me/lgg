<?php

declare(strict_types=1);

return [
    'module' => 'Personal',
    'identity' => [
        'staff_invited' => [
            'label' => 'Willkommensnachricht bei Kontoerstellung',
            'title' => 'Willkommen im Team',
            'body' => 'Hallo :name, für Sie wurde ein Konto erstellt. Ihre Benachrichtigungen erscheinen hier.',
        ],
        'staff_role_assigned' => [
            'label' => 'Änderung meiner Rolle',
            'title' => 'Ihre Rolle hat sich geändert',
            'body' => 'Hallo :name, Ihre Rolle wurde aktualisiert. Melden Sie sich erneut an, um Ihre neuen Zugriffe zu sehen.',
        ],
        'staff_suspended' => [
            'label' => 'Mitarbeiterkonto gesperrt',
            'title' => 'Mitarbeiterkonto gesperrt',
            'body' => 'Ein Mitarbeiterkonto wurde soeben gesperrt.',
        ],
    ],
];
