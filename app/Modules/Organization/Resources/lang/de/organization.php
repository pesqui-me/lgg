<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => 'Organisation',
        'branch' => 'Filiale',
        'person' => 'Person',
    ],
    'settings' => [
        'inherited_from' => 'Übernommen von: :scope',
        'default' => 'Standardwert',
        'reset' => 'Auf übernommenen Wert zurücksetzen',
    ],
    'errors' => [
        'setting_unknown' => 'Die Einstellung „:key“ existiert nicht.',
        'setting_value' => 'Der für „:key“ eingegebene Wert ist ungültig.',
        'setting_scope' => 'Die Einstellung „:key“ kann auf Ebene :scope nicht geändert werden.',
        'setting_scope_id' => 'Bitte geben Sie die :scope an.',
        'branch_code_taken' => 'Der Code „:code“ wird bereits von einer anderen Filiale verwendet.',
        'branch_timezone' => 'Die Zeitzone „:timezone“ ist unbekannt.',
        'branch_licence_limit' => 'Ihre Lizenz erlaubt :max Filiale(n). Wenden Sie sich an den Anbieter, um weitere hinzuzufügen.',
    ],
    'profile' => [
        'nav_description' => 'Name, Logo, Farbe und Kontaktdaten des Unternehmens.',
        'title' => 'Organisation',
        'intro' => 'Die Identität Ihres Unternehmens: Sie erscheint in der App, in E-Mails und später auf der öffentlichen Website.',
        'nav' => 'Organisation',
        'logo' => 'Logo',
        'logo_add' => 'Logo hinzufügen',
        'logo_replace' => 'Logo ersetzen',
        'logo_remove' => 'Logo entfernen',
        'logo_hint' => 'PNG, JPG oder WebP, höchstens 1 MB. Transparenter Hintergrund empfohlen.',
        'logo_light' => 'Auf hellem Hintergrund',
        'logo_dark' => 'Auf dunklem Hintergrund',
        'logo_dark_hint' => 'Helle Version des Logos für die öffentliche Website und das Terminal. Ohne sie wird das Logo daneben verwendet.',
        'uploading' => 'Wird hochgeladen…',
        'identity' => 'Identität und Einstellungen',
        'name' => 'Name des Unternehmens',
        'color' => 'Markenfarbe',
        'preview' => 'Vorschau',
        'contact_email' => 'Kontakt-E-Mail',
        'contact_phone' => 'Kontakttelefon',
        'currency' => 'Währung',
        'currency_hint' => 'Code mit 3 Buchstaben, z. B. XOF, EUR.',
        'timezone' => 'Zeitzone',
        'locale' => 'Standardsprache',
        'save' => 'Speichern',
        'saved' => 'Gespeichert.',
    ],
    'locales' => [
        'fr' => 'Français',
        'en' => 'English',
        'zh' => '中文（简体）',
        'de' => 'Deutsch',
        'es' => 'Español',
    ],
];
