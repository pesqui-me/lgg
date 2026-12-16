<?php

declare(strict_types=1);

return [
    'module' => 'Produkte und Bestand',
    'inventory' => [
        'stock_low' => [
            'label' => 'Niedriger Bestand',
            'title' => ':product: nur noch :stock',
            'body' => 'In :branch unter dem Meldebestand (:threshold). Zeit nachzubestellen.',
        ],
        'stock_negative' => [
            'label' => 'Negativer Bestand',
            'title' => ':product: Bestand :stock',
            'body' => 'In :branch verkauft, obwohl der Bestand bei null war. Vermutlich wurde eine Lieferung nicht erfasst.',
        ],
    ],
];
