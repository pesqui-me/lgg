<?php

declare(strict_types=1);

return [
    'module' => 'Website',
    'site' => [
        'reserved' => [
            'label' => 'Online booking',
            'title' => ':client booked at :branch',
            'body' => ':offer, code :code, to pay at the front desk before :until.',
        ],
        'reservation_lapsed' => [
            'label' => 'Unpaid booking',
            'title' => 'Booking by :client unpaid at :branch',
            'body' => ':offer, code :code: the time limit has passed (:until). Call the client back or let it go.',
        ],
    ],
];
