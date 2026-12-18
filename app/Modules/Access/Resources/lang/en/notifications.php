<?php

declare(strict_types=1);

return [
    'module' => 'Access',
    'access' => [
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
