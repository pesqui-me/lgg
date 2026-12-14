<?php

declare(strict_types=1);

return [
    'nav' => [
        'home' => 'Start',
        'settings' => 'Einstellungen',
    ],
    'menu' => [
        'open' => 'Menü öffnen',
        'close' => 'Menü schließen',
    ],
    'header' => [
        'all_branches' => 'Alle Standorte',
        'datetime' => 'dddd, D. MMMM · HH:mm [Uhr]',
    ],
    'user' => [
        'logout' => 'Abmelden',
    ],
    'settings' => [
        'title' => 'Einstellungen',
        'intro' => 'Einstellungen des Unternehmens. Jede Person sieht hier nur, was sie ändern darf; das übrige Team hat keinen Zugriff.',
    ],
    'home' => [
        'all_branches' => 'Alle Filialen',
        'morning' => 'Guten Tag :name',
        'evening' => 'Guten Abend :name',
        'new_sale' => 'Neuer Verkauf',
        'new_client' => 'Neuer Kunde',
        'search_label' => 'Kunden suchen',
        'search_placeholder' => 'Kunden suchen: Name, Telefon oder Code',
        'search_submit' => 'Suchen',
        'todo' => [
            'title' => 'Heute zu erledigen',
            'none' => 'Nichts offen: alles ist erledigt.',
        ],
        'day' => [
            'title' => 'Der Tag in :branch',
            'subtitle' => 'Verglichen mit einem üblichen :weekday zur gleichen Uhrzeit',
            'no_history' => 'Heute. Der Vergleich folgt nach einigen Wochen Betrieb.',
            'usual' => 'üblich :value',
            'now' => 'heute',
        ],
        'point' => [
            'title' => 'Tagesbericht',
            'subtitle' => 'Bereit zum Einfügen in WhatsApp.',
            'heading' => 'Tagesbericht · :branch',
            'when' => ':date, :time',
            'todo' => 'Zu erledigen:',
            'usual' => 'üblich: :value',
            'line' => ':label: :value',
            'copy' => 'Kopieren',
            'copied' => 'Kopiert',
            'share' => 'WhatsApp',
        ],
        'branches' => [
            'title' => 'Ihre Clubs',
            'period' => 'Zeitraum',
            'all' => 'Alle Filialen',
            'periods' => ['jour' => 'Heute', 'semaine' => 'Woche', 'mois' => 'Monat'],
            'versus' => ['jour' => 'Verglichen mit einem üblichen gleichen Tag zur gleichen Uhrzeit.', 'semaine' => 'Verglichen mit der Vorwoche zum gleichen Zeitpunkt.', 'mois' => 'Verglichen mit dem Vormonat zum gleichen Zeitpunkt.'],
            'todos' => '{1} :count offen|[2,*] :count offen',
            'open' => ':branch öffnen',
        ],
    ],
    'command' => [
        'label' => 'Befehlsleiste',
        'open' => 'Befehlsleiste öffnen',
        'placeholder' => 'Kunde, Verkauf oder Aktion suchen…',
        'input_label' => 'Suchen',
        'actions' => 'Aktionen',
        'go_to' => 'Gehe zu',
        'empty' => 'Nichts gefunden für „:term“.',
        'count' => '{0} Keine Ergebnisse|{1} :count Ergebnis|[2,*] :count Ergebnisse',
        'close' => 'Schließen',
        'enter_to_open' => 'Eingabe zum Öffnen',
        'hint_choose' => 'auswählen',
        'hint_open' => 'öffnen',
        'hint_close' => 'schließen',
        'keys' => [
            'shift' => 'Umschalt',
            'enter' => 'Eingabe',
            'esc' => 'Esc',
        ],
        'help' => [
            'title' => 'Tastenkürzel',
            'button' => 'Kürzel',
            'open_bar' => 'Befehlsleiste öffnen',
            'show_help' => 'Kürzel anzeigen',
            'choose' => 'Zeile auswählen',
            'open_line' => 'Gewählte Zeile öffnen',
            'close' => 'Leiste oder Hilfe schließen',
        ],
    ],
];
