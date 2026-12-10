<?php

declare(strict_types=1);

return [
    'module' => 'Personal',
    'identity' => [
        'staff_invited' => [
            'label' => 'Mensaje de bienvenida al crear mi cuenta',
            'title' => 'Bienvenido al equipo',
            'body' => 'Hola :name, se ha creado una cuenta para usted. Sus notificaciones aparecerán aquí.',
        ],
        'staff_role_assigned' => [
            'label' => 'Cambio de mi rol',
            'title' => 'Su rol ha cambiado',
            'body' => 'Hola :name, su rol se ha actualizado. Vuelva a iniciar sesión para ver sus nuevos accesos.',
        ],
        'staff_suspended' => [
            'label' => 'Cuenta de personal suspendida',
            'title' => 'Cuenta de personal suspendida',
            'body' => 'Se acaba de suspender una cuenta del personal.',
        ],
    ],
];
