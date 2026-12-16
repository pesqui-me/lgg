<?php

declare(strict_types=1);

return [
    'module' => 'Trésorerie',
    'finance' => [
        'cash_held' => [
            'label' => 'Argent gardé en main trop longtemps',
            'title' => ':holder garde :amount',
            'body' => 'Une partie est gardée depuis :days jours. Pensez à la déposer au coffre, à la banque ou en Mobile Money.',
        ],
    ],
];
