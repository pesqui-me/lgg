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
    'bell' => [
        'label' => '{0} Notificaciones|{1} Notificaciones: 1 sin leer|[2,*] Notificaciones: :count sin leer',
    ],
    'inbox' => [
        'title' => 'Notificaciones',
        'mark_all' => 'Marcar todo como leído',
        'mark_read' => 'Marcar como leído',
        'see_all' => 'Ver todas las notificaciones',
        'tab_all' => 'Todas',
        'tab_todo' => 'Pendientes (:count)',
        'open_action' => 'Pendiente',
        'empty' => 'Todavía no hay notificaciones.',
        'empty_todo' => 'Nada pendiente. Todo está al día.',
    ],
];
