<?php

declare(strict_types=1);

return [
    'module' => 'Site',
    'site' => [
        'reserved' => [
            'label' => 'Réservation en ligne',
            'title' => ':client a réservé à :branch',
            'body' => ':offer, code :code, à payer à l\'accueil avant :until.',
        ],
        'reservation_lapsed' => [
            'label' => 'Réservation non payée',
            'title' => 'Réservation de :client non payée à :branch',
            'body' => ':offer, code :code : le délai est passé (:until). Rappelez le client ou laissez tomber.',
        ],
    ],
];
