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
    ],
];
