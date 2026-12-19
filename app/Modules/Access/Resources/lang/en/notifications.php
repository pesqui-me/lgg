<?php

declare(strict_types=1);

return [
    'module' => 'Access',
    'access' => [
        'almost_full' => [
            'label' => 'Gym almost full',
            'title' => ':branch almost full',
            'body' => ':inside people inside for :capacity places.',
        ],
        'offline_check' => [
            'label' => 'Offline passages to check',
            'title' => ':count offline passage(s) to check at :branch',
            'body' => 'Let in during the outage, refused when the network came back: :clients.',
        ],
        'lent_card' => [
            'label' => 'Lent card?',
            'title' => 'Lent card? :client at :branch',
            'body' => 'Their card was used at :other :minutes min earlier. Check the photo next time.',
        ],
        'let_in' => [
            'label' => 'Client let in',
            'title' => ':client let in at :branch',
            'body' => ':why. Reason: :motive. By :by.',
        ],
    ],
];
