<?php

declare(strict_types=1);

return [
    'module' => 'Verkäufe',
    'sales' => [
        'sale_refunded' => [
            'label' => 'Verkauf erstattet',
            'title' => 'Verkauf :reference erstattet',
            'body' => ':amount erstattet. Grund: :reason',
        ],
        'sale_cancelled' => [
            'label' => 'Verkauf innerhalb von 15 Minuten storniert',
            'title' => 'Verkauf :reference storniert',
            'body' => ':amount zurückgegeben. Grund: :reason',
        ],
    ],
];
