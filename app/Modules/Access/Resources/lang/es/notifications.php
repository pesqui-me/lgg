<?php

declare(strict_types=1);

return [
    'module' => 'Acceso',
    'access' => [
        'lent_card' => [
            'label' => '¿Tarjeta prestada?',
            'title' => '¿Tarjeta prestada? :client en :branch',
            'body' => 'Su tarjeta se usó en :other :minutes min antes. Mire la foto la próxima vez.',
        ],
        'let_in' => [
            'label' => 'Cliente dejado entrar',
            'title' => ':client dejado entrar en :branch',
            'body' => ':why. Motivo: :motive. Por :by.',
        ],
    ],
];
