<?php

declare(strict_types=1);

return [
    'module' => 'Zugang',
    'access' => [
        'almost_full' => [
            'label' => 'Studio fast voll',
            'title' => ':branch fast voll',
            'body' => ':inside Personen im Studio bei :capacity Plätzen.',
        ],
        'offline_check' => [
            'label' => 'Offline-Durchgänge zu prüfen',
            'title' => ':count Offline-Durchgang/Durchgänge zu prüfen in :branch',
            'body' => 'Während des Ausfalls eingelassen, bei Rückkehr des Netzes abgelehnt: :clients.',
        ],
        'lent_card' => [
            'label' => 'Verliehene Karte?',
            'title' => 'Verliehene Karte? :client in :branch',
            'body' => 'Die Karte wurde :minutes Min. vorher in :other benutzt. Beim nächsten Mal das Foto prüfen.',
        ],
        'let_in' => [
            'label' => 'Mitglied eingelassen',
            'title' => ':client in :branch eingelassen',
            'body' => ':why. Grund: :motive. Von :by.',
        ],
    ],
];
