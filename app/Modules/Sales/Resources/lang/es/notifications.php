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
        'tab_limit_reached' => [
            'label' => 'Fiado: límite alcanzado',
            'title' => 'Límite del fiado de :client',
            'body' => 'Recepción no pudo añadir :amount: el fiado está en :due de :limit.',
        ],
    ],
];
