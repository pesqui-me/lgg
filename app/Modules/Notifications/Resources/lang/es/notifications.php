<?php

declare(strict_types=1);

return [
    'channels' => [
        'in_app' => 'En la aplicación',
        'mail' => 'Correo electrónico',
        'push' => 'Notificación push',
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
    ],
    'importance' => [
        'info' => 'Información',
        'action' => 'Pendiente',
        'urgent' => 'Urgente',
    ],
    'timing' => [
        'immediate' => 'Inmediato',
        'grouped' => 'Agrupado',
        'daily_digest' => 'Resumen de la noche',
    ],
    'digest' => [
        'subject' => 'Resumen: :count notificación(es)',
        'heading' => 'Su resumen',
    ],
    'errors' => [
        'unknown_rule' => 'La regla «:code» no existe.',
        'mandatory' => 'La regla «:code» es obligatoria y no se puede desactivar.',
        'fields' => 'La regla «:code» no se puede modificar así: :fields.',
    ],
];
