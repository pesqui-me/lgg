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
    'preferences' => [
        'title' => 'Mis notificaciones',
        'intro' => 'Elija qué recibe y por qué canal.',
        'rules_title' => 'Lo que recibo',
        'mandatory' => 'Obligatoria: siempre se envía.',
        'muted' => 'Silenciada: ya no la recibe.',
        'mute' => 'Silenciar',
        'unmute' => 'Reactivar',
        'empty' => 'Por ahora ninguna notificación le concierne.',
        'quiet_title' => 'Horas de silencio',
        'quiet_intro' => 'Durante este horario solo le molestan las notificaciones urgentes. Las demás llegan al terminar.',
        'quiet_enabled' => 'Activar las horas de silencio',
        'quiet_start' => 'Inicio',
        'quiet_end' => 'Fin',
        'save' => 'Guardar',
        'saved' => 'Guardado.',
        'link' => 'Ajustes',
    ],
];
