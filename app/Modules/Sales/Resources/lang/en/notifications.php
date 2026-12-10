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
    ],
];
