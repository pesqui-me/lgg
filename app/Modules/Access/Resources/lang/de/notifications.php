<?php

declare(strict_types=1);

return [
    'module' => 'Zugang',
    'access' => [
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
