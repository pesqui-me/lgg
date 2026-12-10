<?php

declare(strict_types=1);

return [
    'panel' => [
        'title' => 'Zugangsrechte',
        'none' => 'Keine Zugangsrechte für diesen Kunden.',
        'all_branches' => 'Alle Studios',
        'period' => 'vom :from bis :to',
        'from' => 'ab :from',
        'sessions' => '{1} :count Einheit|[2,*] :count Einheiten',
        'paused_days' => '{1} :count Pausentag|[2,*] :count Pausentage',
        'pause_period' => 'Pausiert vom :from bis :to',
        'cancelled' => 'Storniert: :reason',
    ],
    'status' => [
        'scheduled' => 'Geplant',
        'active' => 'Aktiv',
        'paused' => 'Pausiert',
        'expired' => 'Abgelaufen',
        'cancelled' => 'Storniert',
    ],
    'actions' => [
        'pause' => 'Pausieren',
        'resume' => 'Jetzt fortsetzen',
        'cancel' => 'Recht stornieren',
        'confirm_pause' => 'Pause bestätigen',
        'confirm_cancel' => 'Stornierung bestätigen',
        'close' => 'Schließen',
    ],
    'pause' => [
        'start' => 'Pausenbeginn',
        'days' => 'Anzahl Tage',
        'left' => '{0} Keine Pausentage mehr|{1} :count Tag übrig|[2,*] :count Tage übrig',
        'reason' => 'Grund (optional)',
    ],
    'cancel' => [
        'reason' => 'Stornierungsgrund',
        'hint' => 'Pflicht. Er bleibt in der Kundenhistorie.',
    ],
    'grant' => [
        'branch' => 'Studio',
        'offer' => 'Angebot',
        'starts_on' => 'Beginn',
        'action' => 'Recht hinzufügen',
        'hint' => 'Ein zukünftiges Startdatum erzeugt einen Vorverkauf: Das Recht wird an diesem Tag aktiv. Die Zahlung erfolgt über das Verkaufsmodul.',
    ],
    'errors' => [
        'unknown_client' => 'Dieser Kunde existiert nicht.',
        'offer_not_sold' => 'Dieses Angebot wird in diesem Studio nicht verkauft.',
        'pause_not_allowed' => 'Dieses Recht kann nicht pausiert werden.',
        'pause_in_past' => 'Eine Pause kann nicht in der Vergangenheit beginnen.',
        'pause_too_short' => 'Eine Pause dauert mindestens :min Tage.',
        'pause_quota' => 'Noch :left Pausentage für dieses Recht.',
        'pause_overlap' => 'Diese Pause überschneidet sich mit einer anderen.',
        'no_pause' => 'Keine laufende oder geplante Pause.',
        'already_cancelled' => 'Dieses Recht ist bereits storniert.',
        'reason_required' => 'Geben Sie einen Grund mit mindestens 5 Zeichen an.',
    ],
];
