<?php

declare(strict_types=1);

return [
    'module' => 'Acceso',
    'access' => [
        'almost_full' => [
            'label' => 'Gimnasio casi lleno',
            'title' => ':branch casi lleno',
            'body' => ':inside personas dentro para :capacity plazas.',
        ],
        'offline_check' => [
            'label' => 'Pasos sin conexión a revisar',
            'title' => ':count paso(s) sin conexión a revisar en :branch',
            'body' => 'Entraron durante el corte, rechazados al volver la red: :clients.',
        ],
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
