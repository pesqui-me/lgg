<?php

declare(strict_types=1);

return [
    'providers' => [
        'fedapay' => 'Mobile Money und Bankkarte',
        'kkiapay' => 'Mobile Money, Bankkarte und KkiaPay-Wallet',
    ],
    'status' => [
        'succeeded' => 'Bezahlt',
        'pending' => 'Ausstehend',
        'expired' => 'Nicht abgeschlossen',
    ],
    'checkout' => [
        'title' => 'Zahlung',
        'choose' => 'Wie möchten Sie bezahlen?',
        'pay_with' => 'Bezahlen mit',
        'redirecting' => 'Zahlung wird geöffnet…',
        'paid' => 'Zahlung erhalten, danke!',
        'paid_hint' => 'Ihre Zahlung über :provider ist bestätigt.',
        'continue' => 'Weiter',
        'back' => 'Zurück',
        'expired' => 'Diese Zahlungsanfrage ist abgelaufen. Bitte beginnen Sie erneut auf der Website.',
        'not_confirmed' => 'Ihre Zahlung ist noch nicht bestätigt. Wenn Sie bezahlt haben, kommt die Bestätigung in Kürze; sonst können Sie es erneut versuchen.',
        'unavailable' => 'Online-Zahlung ist derzeit nicht verfügbar.',
    ],
    'settings' => [
        'nav_description' => 'Online-Zahlungsarten für Kundinnen und Kunden.',
        'nav' => 'Online-Zahlung',
        'title' => 'Online-Zahlung',
        'intro' => 'Aktivieren Sie die Zahlungsarten für Ihre Kunden auf der Website. Sind mehrere aktiv, wählt der Kunde.',
        'providers' => 'Anbieter',
        'keys_ok' => 'Schlüssel vorhanden',
        'keys_missing' => 'Schlüssel fehlen auf dem Server',
        'sandbox' => 'Testmodus',
        'live' => 'Echtbetrieb',
        'currency_unsupported' => ':currency nicht unterstützt',
        'webhook' => 'Benachrichtigungsadresse, die beim Anbieter einzutragen ist',
        'keys_hint' => 'Die Schlüssel jedes Anbieters werden auf dem Server (.env-Datei) eingetragen, nie in der Anwendung.',
        'save' => 'Speichern',
        'saved' => 'Einstellungen gespeichert.',
        'test' => 'Testzahlung durchführen',
        'test_description' => 'Testzahlung',
        'not_licensed' => 'Ihre Lizenz umfasst noch keine Online-Zahlung. Wenden Sie sich an den Herausgeber.',
        'recent' => 'Letzte Zahlungen',
        'none' => 'Noch keine Zahlungen.',
    ],
    'errors' => [
        'amount' => 'Der Betrag muss positiv sein.',
        'no_provider' => 'Keine Online-Zahlungsart ist aktiv.',
        'closed' => 'Diese Zahlungsanfrage kann nicht mehr bezahlt werden.',
        'provider_unavailable' => ':provider ist nicht verfügbar.',
        'gateway' => ':provider antwortet gerade nicht. Bitte versuchen Sie es gleich noch einmal.',
    ],
];
