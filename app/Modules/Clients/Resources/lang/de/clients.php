<?php

declare(strict_types=1);

return [
    'nav' => 'Kunden',
    'list' => [
        'title' => 'Kunden',
        'intro' => 'Ein Datensatz pro Kunde, gültig in allen Studios.',
        'new' => 'Neuer Kunde',
        'search' => 'Suchen',
        'search_hint' => 'Code, Name, Telefon oder E-Mail',
        'show_archived' => 'Archivierte anzeigen',
        'empty' => 'Noch keine Kunden.',
        'no_match' => 'Kein Kunde entspricht dieser Suche.',
    ],
    'form' => [
        'new' => 'Neuer Kunde',
        'identity' => 'Identität und Kontakt',
        'create' => 'Datensatz anlegen',
        'save' => 'Speichern',
        'created' => 'Datensatz angelegt. Kundencode: :code',
        'saved' => 'Datensatz gespeichert.',
        'since' => 'Kunde seit :date',
        'contact_hint' => 'Telefon oder E-Mail ist Pflicht, um den Kunden zu finden und zu erreichen.',
        'archive' => 'Datensatz archivieren',
        'archive_confirm' => 'Diesen Datensatz archivieren? Er bleibt sichtbar und kann wiederhergestellt werden.',
        'archived' => 'Datensatz archiviert.',
        'archived_badge' => 'Archiviert',
        'restore' => 'Datensatz wiederherstellen',
    ],
    'fields' => [
        'first_name' => 'Vorname',
        'last_name' => 'Nachname',
        'phone' => 'Telefon',
        'email' => 'E-Mail',
        'birth_date' => 'Geburtsdatum',
        'gender' => 'Geschlecht',
        'not_said' => 'Keine Angabe',
        'home_branch' => 'Stammstudio',
        'notes' => 'Interne Notizen',
    ],
    'genders' => [
        'f' => 'Weiblich',
        'm' => 'Männlich',
        'x' => 'Divers',
    ],
    'duplicates' => [
        'title' => 'Dieser Kunde existiert vielleicht schon. Prüfen Sie diese Datensätze:',
        'create_anyway' => 'Nicht dieselbe Person, trotzdem anlegen',
    ],
    'merge' => [
        'title' => 'Dublette zusammenführen',
        'intro' => 'Hat dieser Kunde einen zweiten Datensatz, geben Sie dessen Code ein: fehlende Angaben werden übernommen, dann wird er archiviert. Der Code :code bleibt.',
        'code' => 'Code der Dublette',
        'action' => 'Zusammenführen',
        'confirm' => 'Diese Dublette zusammenführen? Das lässt sich nicht rückgängig machen.',
        'done' => 'Datensatz :code wurde hier zusammengeführt.',
    ],
    'errors' => [
        'name_required' => 'Vor- und Nachname sind Pflicht.',
        'email_invalid' => 'Diese E-Mail-Adresse ist ungültig.',
        'contact_required' => 'Geben Sie mindestens Telefon oder E-Mail an.',
        'unknown_branch' => 'Dieses Studio existiert nicht.',
        'merged' => 'Dieser Datensatz wurde zusammengeführt.',
        'merge_same' => 'Ein Datensatz kann nicht mit sich selbst zusammengeführt werden.',
        'merge_archived' => 'Beide Datensätze müssen aktiv sein.',
        'not_found' => 'Kein aktiver Datensatz mit diesem Code.',
    ],
    'home' => [
        'figure_new' => 'Neue Kunden',
    ],
    'command' => [
        'group' => 'Kunden',
        'new' => 'Neuer Kunde',
        'new_named' => 'Neuer Kunde „:term“',
        'keywords' => 'Kunde, Mitglied, anmelden, hinzufügen, anlegen',
    ],
];
