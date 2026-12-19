<?php

declare(strict_types=1);

return [
    'module' => 'Website',
    'site' => [
        'reserved' => [
            'label' => 'Online-Reservierung',
            'title' => ':client hat bei :branch reserviert',
            'body' => ':offer, Code :code, vor :until am Empfang zu zahlen.',
        ],
        'reservation_lapsed' => [
            'label' => 'Unbezahlte Reservierung',
            'title' => 'Reservierung von :client bei :branch unbezahlt',
            'body' => ':offer, Code :code: Die Frist ist abgelaufen (:until). Rufen Sie den Kunden an oder lassen Sie es.',
        ],
    ],
];
