<?php

declare(strict_types=1);

return [
    'module' => 'Paiement en ligne',
    'payments' => [
        'payment_succeeded' => [
            'label' => 'Paiement en ligne reçu',
            'title' => 'Paiement reçu : :amount',
            'body' => ':customer a payé « :description » via :provider.',
        ],
    ],
];
