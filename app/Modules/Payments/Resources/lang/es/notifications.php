<?php

declare(strict_types=1);

return [
    'module' => 'Pago en línea',
    'payments' => [
        'payment_succeeded' => [
            'label' => 'Pago en línea recibido',
            'title' => 'Pago recibido: :amount',
            'body' => ':customer pagó «:description» mediante :provider.',
        ],
    ],
];
