<?php

declare(strict_types=1);

return [
    'module' => 'Products and stock',
    'inventory' => [
        'stock_low' => [
            'label' => 'Low stock',
            'title' => ':product: only :stock left',
            'body' => 'At :branch, below the alert level (:threshold). Time to reorder.',
        ],
        'stock_negative' => [
            'label' => 'Negative stock',
            'title' => ':product: stock at :stock',
            'body' => 'At :branch, sold while the stock was at zero. A delivery was probably not entered.',
        ],
    ],
];
