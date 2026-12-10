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
    ],
];
