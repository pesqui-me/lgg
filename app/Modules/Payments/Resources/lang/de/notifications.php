<?php

declare(strict_types=1);

return [
    'module' => 'Online-Zahlung',
    'payments' => [
        'payment_succeeded' => [
            'label' => 'Online-Zahlung erhalten',
            'title' => 'Zahlung erhalten: :amount',
            'body' => ':customer hat „:description“ über :provider bezahlt.',
        ],
    ],
];
