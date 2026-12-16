<?php

declare(strict_types=1);

return [
    'module' => 'Ventas',
    'sales' => [
        'sale_refunded' => [
            'label' => 'Venta reembolsada',
            'title' => 'Venta :reference reembolsada',
            'body' => ':amount devueltos. Motivo: :reason',
        ],
        'sale_cancelled' => [
            'label' => 'Venta anulada en los 15 minutos',
            'title' => 'Venta :reference anulada',
            'body' => ':amount devueltos. Motivo: :reason',
        ],
    ],
];
