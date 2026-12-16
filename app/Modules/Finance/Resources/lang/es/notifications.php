<?php

declare(strict_types=1);

return [
    'module' => 'Tesorería',
    'finance' => [
        'cash_held' => [
            'label' => 'Dinero en mano demasiado tiempo',
            'title' => ':holder guarda :amount',
            'body' => 'Una parte se guarda desde hace :days días. Recuerde depositarla en la caja fuerte, el banco o Mobile Money.',
        ],
    ],
];
