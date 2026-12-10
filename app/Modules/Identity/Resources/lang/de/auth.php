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
    'forgot' => [
        'link' => 'Passwort vergessen?',
        'title' => 'Passwort vergessen',
        'intro' => 'Geben Sie Ihre E-Mail-Adresse ein: Sie erhalten einen Link, um ein neues Passwort zu wählen.',
        'submit' => 'Link senden',
        'sent' => 'Falls ein Konto mit dieser Adresse existiert, wurde soeben ein Link gesendet. Prüfen Sie auch den Spam-Ordner.',
        'back' => 'Zurück zur Anmeldung',
    ],
    'reset' => [
        'title' => 'Neues Passwort',
        'intro' => 'Hallo :name. Wählen Sie Ihr neues Passwort.',
        'submit' => 'Passwort speichern',
        'mail_subject' => 'Neues Passwort für :app',
        'mail_body' => 'Hallo :name, Sie haben eine Änderung Ihres Passworts für :app angefordert. Wählen Sie es über diesen Link, 7 Tage gültig. Falls Sie nichts angefordert haben, ignorieren Sie diese E-Mail.',
        'mail_button' => 'Neues Passwort wählen',
    ],
];
