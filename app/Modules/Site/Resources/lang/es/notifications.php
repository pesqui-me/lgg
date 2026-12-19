<?php

declare(strict_types=1);

return [
    'module' => 'Sitio web',
    'site' => [
        'reserved' => [
            'label' => 'Reserva en línea',
            'title' => ':client reservó en :branch',
            'body' => ':offer, código :code, a pagar en recepción antes del :until.',
        ],
        'reservation_lapsed' => [
            'label' => 'Reserva sin pagar',
            'title' => 'Reserva de :client sin pagar en :branch',
            'body' => ':offer, código :code: el plazo venció (:until). Llame al cliente o déjelo.',
        ],
    ],
];
