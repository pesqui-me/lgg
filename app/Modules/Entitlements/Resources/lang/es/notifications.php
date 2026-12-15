<?php

declare(strict_types=1);

return [
    'module' => 'Abonos',
    'entitlements' => [
        'pause_requested' => [
            'label' => 'Pausa solicitada desde el teléfono',
            'title' => 'Pausa solicitada: :client',
            'body' => ':offer, :days días a partir del :from: acepte o rechace en su ficha.',
        ],
        'reminder_ends_soon' => [
            'label' => 'El abono termina en 7 días',
            'title' => 'El abono termina en 7 días: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'reminder_ends_tomorrow' => [
            'label' => 'El abono termina mañana',
            'title' => 'El abono termina mañana: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'reminder_ended' => [
            'label' => 'Terminado hace 3 días, sin renovar',
            'title' => 'Terminado hace 3 días, sin renovar: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'reminder_pause_ends' => [
            'label' => 'Vuelta de la pausa en 3 días',
            'title' => 'Vuelta de la pausa en 3 días: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'reminder_pass_low' => [
            'label' => 'Bono casi agotado',
            'title' => 'Bono casi agotado: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
    ],
];
