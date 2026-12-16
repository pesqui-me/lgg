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
    ],
];
