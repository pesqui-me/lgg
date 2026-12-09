<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => 'organización',
        'branch' => 'sucursal',
        'person' => 'persona',
    ],
    'settings' => [
        'inherited_from' => 'Heredado de: :scope',
        'default' => 'Valor predeterminado',
        'reset' => 'Volver al valor heredado',
    ],
    'errors' => [
        'setting_unknown' => 'El ajuste «:key» no existe.',
        'setting_value' => 'El valor introducido para «:key» no es válido.',
        'setting_scope' => 'El ajuste «:key» no se puede cambiar a nivel de :scope.',
        'setting_scope_id' => 'Indique la :scope correspondiente.',
        'branch_code_taken' => 'El código «:code» ya lo usa otra sucursal.',
        'branch_timezone' => 'La zona horaria «:timezone» es desconocida.',
        'branch_licence_limit' => 'Su licencia permite :max sucursal(es). Contacte con el editor para añadir más.',
    ],
];
