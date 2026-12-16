<?php

declare(strict_types=1);

return [
    'module' => 'Produits et stock',
    'inventory' => [
        'stock_low' => [
            'label' => 'Stock bas',
            'title' => ':product : plus que :stock',
            'body' => 'À :branch, sous le seuil d\'alerte (:threshold). Pensez à commander.',
        ],
        'stock_negative' => [
            'label' => 'Stock négatif',
            'title' => ':product : stock à :stock',
            'body' => 'À :branch, vendu alors que le stock était à zéro. Une réception a sans doute été oubliée.',
        ],
    ],
];
