<?php

declare(strict_types=1);

return [
    'module' => 'Mitgliedschaften',
    'entitlements' => [
        'pause_requested' => [
            'label' => 'Pause vom Handy angefragt',
            'title' => 'Pause angefragt: :client',
            'body' => ':offer, :days Tage ab :from: in der Kundenakte annehmen oder ablehnen.',
        ],
        'reminder_ends_soon' => [
            'label' => 'Mitgliedschaft endet in 7 Tagen',
            'title' => 'Mitgliedschaft endet in 7 Tagen: :count Kunde(n)',
            'body' => ':clients. Siehe Nachfassen.',
        ],
        'reminder_ends_tomorrow' => [
            'label' => 'Mitgliedschaft endet morgen',
            'title' => 'Mitgliedschaft endet morgen: :count Kunde(n)',
            'body' => ':clients. Siehe Nachfassen.',
        ],
        'reminder_ended' => [
            'label' => 'Seit 3 Tagen abgelaufen, nicht verlängert',
            'title' => 'Seit 3 Tagen abgelaufen, nicht verlängert: :count Kunde(n)',
            'body' => ':clients. Siehe Nachfassen.',
        ],
        'reminder_pause_ends' => [
            'label' => 'Rückkehr aus der Pause in 3 Tagen',
            'title' => 'Rückkehr aus der Pause in 3 Tagen: :count Kunde(n)',
            'body' => ':clients. Siehe Nachfassen.',
        ],
        'reminder_pass_low' => [
            'label' => 'Karte fast aufgebraucht',
            'title' => 'Karte fast aufgebraucht: :count Kunde(n)',
            'body' => ':clients. Siehe Nachfassen.',
        ],
        'days_gifted' => [
            'label' => 'Von der Leitung geschenkte Tage',
            'title' => 'Geschenkte Tage: :client',
            'body' => ':days T auf :offer · :reason · von :by.',
        ],
        'gift_requested' => [
            'label' => 'Bei der Geschäftsleitung angefragte Tage',
            'title' => 'Geschenkte Tage zu entscheiden: :client',
            'body' => ':days T auf :offer · :reason · angefragt von :by. In der Kundenakte schenken oder ablehnen.',
        ],
        'gift_accepted' => [
            'label' => 'Von der Geschäftsleitung geschenkte Tage',
            'title' => 'Geschenkte Tage bewilligt: :client',
            'body' => 'Die Geschäftsleitung schenkt :days T auf :offer. Sie können den Kunden informieren.',
        ],
        'gift_refused' => [
            'label' => 'Von der Geschäftsleitung abgelehnte Tage',
            'title' => 'Geschenkte Tage abgelehnt: :client',
            'body' => 'Die Geschäftsleitung schenkt die angefragten :days T auf :offer nicht. Ihre Nachricht steht im Verlauf des Kunden.',
        ],
        'access_blocked' => [
            'label' => 'Zutritt von der Leitung gesperrt',
            'title' => 'Zutritt gesperrt: :client',
            'body' => ':reason · von :by. Der Scan verweigert den Zutritt bis zur Freigabe.',
        ],
        'blocked_at_desk' => [
            'label' => 'Gesperrter Kunde am Empfang',
            'title' => 'Am Empfang: :client (Zutritt gesperrt)',
            'body' => ':reason. :by wartet am Empfang. Bei Klärung in der Akte freigeben.',
        ],
        'branch_closed' => [
            'label' => 'Außerplanmäßige Schließung',
            'title' => 'Studio geschlossen :dates',
            'body' => ':reason · eingetragen von :by. :effect',
        ],
        'weekly_report' => [
            'label' => 'Montagsbilanz',
            'title' => 'Wochenbilanz · :branch',
            'body' => 'Woche :week: :summary',
        ],
        'transferred' => [
            'label' => 'Abo übertragen',
            'title' => 'Abo übertragen: :client',
            'body' => ':offer · :what · :origin · :reason · von :by.',
        ],
    ],
];
