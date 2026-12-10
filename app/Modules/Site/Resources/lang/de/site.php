<?php

declare(strict_types=1);

return [
    'nav' => [
        'label' => 'Hauptnavigation',
        'clubs' => 'Unsere Clubs',
        'offers' => 'Angebote',
        'contact' => 'Kontakt',
        'language' => 'Sprache',
    ],
    'defaults' => [
        'hero_title' => 'Trainieren. Bewegen. Leben.',
        'hero_subtitle' => 'Gut ausgestattete Clubs, Trainer vor Ort und einfache Mitgliedschaften. Wählen Sie Ihren Club und starten Sie heute.',
        'about' => 'Wir begrüßen alle Niveaus, vom ersten Training bis zur Wettkampfvorbereitung. Unsere Teams begleiten Sie bei jedem Training.',
    ],
    'home' => [
        'cta_offers' => 'Angebote ansehen',
        'cta_clubs' => 'Club finden',
        'clubs_title' => 'Unsere Clubs',
        'no_club' => 'Unsere Clubs kommen bald.',
        'see_club' => 'Angebote und Infos',
        'offers_title' => 'Unsere Angebote',
        'offers_from' => 'Preise in :club. Jeder Club hat eigene Preise.',
        'no_offer' => 'Die Angebote sind bald online.',
        'all_offers' => 'Alle Angebote',
        'about_title' => 'Was ist :brand?',
    ],
    'offer' => [
        'buy' => 'Kaufen',
        'all_clubs' => 'Zugang zu allen Clubs',
        'one_club' => 'Zugang zu :club',
    ],
    'club' => [
        'offers_title' => 'Angebote dieses Clubs',
        'buy_at_desk' => 'Online-Zahlung kommt bald: Melden Sie sich am Empfang des Clubs an.',
    ],
    'purchase' => [
        'title' => 'Kaufen',
        'your_details' => 'Ihre Angaben',
        'details_hint' => 'Damit senden wir Ihre Quittung und empfangen Sie im Club.',
        'name' => 'Vor- und Nachname',
        'email' => 'E-Mail',
        'phone' => 'Telefon',
        'phone_hint' => 'Ihre Mobile-Money-Nummer, wenn Sie mit Mobile Money zahlen.',
        'continue' => ':amount bezahlen',
        'wait' => 'Einen Moment…',
    ],
    'order' => [
        'title' => 'Ihre Bestellung',
        'paid' => 'Zahlung bestätigt',
        'thanks' => 'Danke, :name!',
        'code_label' => 'Ihr Bestellcode',
        'next' => 'Zeigen Sie diesen Code am Empfang von :club, um Ihren Zugang zu aktivieren.',
        'email_sent' => 'Eine Quittung wurde an :email gesendet.',
        'pending' => 'Zahlung ausstehend',
        'pending_title' => 'Wir warten auf die Bestätigung',
        'pending_hint' => 'Wenn Sie gerade bezahlt haben, kommt die Bestätigung gleich: Laden Sie die Seite neu. Sonst können Sie die Zahlung fortsetzen.',
        'pay' => 'Zahlung fortsetzen',
        'offer' => 'Angebot',
        'club' => 'Club',
        'amount' => 'Betrag',
    ],
    'receipt' => [
        'subject' => ':brand — Ihre Quittung :code',
        'title' => 'Danke, :name!',
        'intro' => 'Ihre Zahlung an :brand ist bestätigt.',
        'button' => 'Bestellung ansehen',
    ],
    'footer' => [
        'tagline' => 'Sport, gemeinsam.',
        'powered' => 'Mit NOGYM betrieben',
    ],
    'studio' => [
        'nav' => 'Website-Studio',
        'title' => 'Website-Studio',
        'intro' => 'Die Texte der Startseite in jeder Sprache. Ein leeres Feld verwendet den Standardtext.',
        'view' => 'Website ansehen',
        'saved' => 'Texte gespeichert.',
        'save' => 'Speichern',
        'default_hint' => 'Standard: „:text“',
        'fields' => [
            'hero_title' => 'Haupttitel',
            'hero_subtitle' => 'Untertitel',
            'about' => 'Über uns',
        ],
    ],
    'errors' => [
        'offer_unavailable' => 'Dieses Angebot wird in diesem Club nicht mehr verkauft.',
        'payment_unavailable' => 'Online-Zahlung ist derzeit nicht verfügbar. Sie können sich am Empfang anmelden.',
        'too_many' => 'Zu viele Versuche. Versuchen Sie es in einer Stunde erneut oder kontaktieren Sie den Club.',
    ],
];
