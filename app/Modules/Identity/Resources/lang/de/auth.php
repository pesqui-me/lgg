<?php

declare(strict_types=1);

return [
    'login' => [
        'title' => 'Anmelden',
        'email' => 'E-Mail-Adresse',
        'password' => 'Passwort',
        'remember' => 'Angemeldet bleiben',
        'submit' => 'Anmelden',
        'failed' => 'E-Mail-Adresse oder Passwort falsch.',
        'suspended' => 'Dieses Konto ist gesperrt. Wenden Sie sich an Ihre Leitung.',
        'throttled' => 'Zu viele Versuche. Versuchen Sie es in :seconds Sekunden erneut.',
    ],
    'invitation' => [
        'title' => 'Passwort festlegen',
        'intro' => 'Willkommen :name. Legen Sie ein Passwort fest, um Ihr Konto zu aktivieren.',
        'password' => 'Neues Passwort',
        'password_confirmation' => 'Passwort bestätigen',
        'submit' => 'Konto aktivieren',
        'invalid' => 'Dieser Link ist nicht mehr gültig. Fordern Sie eine neue Einladung an.',
        'mail_subject' => 'Ihr Zugang zu :app',
        'mail_body' => 'Hallo :name, für Sie wurde ein Konto bei :app erstellt. Legen Sie Ihr Passwort über diesen Link fest (7 Tage gültig):',
        'mail_button' => 'Passwort festlegen',
    ],
    'branch' => [
        'label' => 'Filiale',
        'all' => 'Alle Filialen',
    ],
];
