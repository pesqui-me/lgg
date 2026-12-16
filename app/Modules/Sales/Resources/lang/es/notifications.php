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
        'cash_float_differs' => [
            'label' => 'Caja: fondo distinto al abrir',
            'title' => ':staff abrió con :float',
            'body' => 'El cierre anterior había dejado :proposed en el cajón.',
        ],
        'cash_gap' => [
            'label' => 'Caja: diferencia al cerrar',
            'title' => 'Diferencia de :gap en la caja de :staff',
            'body' => 'Explicación: :reason.',
        ],
        'cash_gap_large' => [
            'label' => 'Caja: gran diferencia (dirección)',
            'title' => 'Gran diferencia de caja: :gap',
            'body' => 'Caja de :staff. Explicación: :reason.',
        ],
        'cash_left_open' => [
            'label' => 'Caja aún abierta por la noche',
            'title' => 'La caja de :staff no está cerrada',
            'body' => 'Abierta :since. Nada se cierra solo: se cierra contando el cajón.',
        ],
    ],
];
