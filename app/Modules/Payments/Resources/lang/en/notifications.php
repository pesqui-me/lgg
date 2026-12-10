<?php

declare(strict_types=1);

return [
    'module' => 'Online payment',
    'payments' => [
        'payment_succeeded' => [
            'label' => 'Online payment received',
            'title' => 'Payment received: :amount',
            'body' => ':customer paid “:description” via :provider.',
        ],
    ],
];
