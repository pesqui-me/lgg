<?php

declare(strict_types=1);

return [
    'module' => 'Productos y stock',
    'inventory' => [
        'stock_low' => [
            'label' => 'Stock bajo',
            'title' => ':product: solo quedan :stock',
            'body' => 'En :branch, por debajo del umbral de alerta (:threshold). Toca hacer un pedido.',
        ],
        'stock_negative' => [
            'label' => 'Stock negativo',
            'title' => ':product: stock en :stock',
            'body' => 'En :branch, vendido cuando el stock estaba a cero. Seguramente se olvidó registrar una recepción.',
        ],
    ],
];
