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
    ],
];
