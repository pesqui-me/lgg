<?php

declare(strict_types=1);

return [
    'roles' => [
        'owner' => 'Propietario',
        'director' => 'Dirección',
        'manager' => 'Gerente',
        'cashier' => 'Caja',
        'reception' => 'Recepción',
        'coach' => 'Entrenador',
    ],
    'errors' => [
        'email_taken' => 'La dirección «:email» ya la usa otra cuenta.',
        'branch_required' => 'Elija la sucursal para este rol.',
        'organization_role_has_no_branch' => 'Este rol abarca toda la organización: no elija sucursal.',
        'unknown_branch' => 'Esta sucursal no existe o ha sido archivada.',
        'not_allowed' => 'No tiene permiso para hacer este cambio.',
        'last_owner' => 'Debe quedar al menos un propietario activo.',
        'self' => 'No puede suspender su propia cuenta.',
    ],
    'command' => [
        'account' => 'Mi cuenta',
        'account_keywords' => 'perfil, código de puesto, código, contraseña, cuenta',
    ],
];
