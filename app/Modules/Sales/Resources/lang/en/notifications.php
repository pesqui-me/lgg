<?php

declare(strict_types=1);

return [
    'module' => 'Sales',
    'sales' => [
        'sale_refunded' => [
            'label' => 'Sale refunded',
            'title' => 'Sale :reference refunded',
            'body' => ':amount returned. Reason: :reason',
        ],
        'sale_cancelled' => [
            'label' => 'Sale cancelled within 15 minutes',
            'title' => 'Sale :reference cancelled',
            'body' => ':amount given back. Reason: :reason',
        ],
        'tab_limit_reached' => [
            'label' => 'Tab: limit reached',
            'title' => ':client\'s tab limit',
            'body' => 'The front desk could not add :amount: the tab is at :due of :limit.',
        ],
    ],
];
