<?php

declare(strict_types=1);

return [
    'module' => 'Abonos',
    'entitlements' => [
        'pause_requested' => [
            'label' => 'Pausa solicitada desde el teléfono',
            'title' => 'Pausa solicitada: :client',
            'body' => ':offer, :days días a partir del :from: acepte o rechace en su ficha.',
        ],
        'reminder_ends_soon' => [
            'label' => 'El abono termina en 7 días',
            'title' => 'El abono termina en 7 días: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'reminder_ends_tomorrow' => [
            'label' => 'El abono termina mañana',
            'title' => 'El abono termina mañana: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'reminder_ended' => [
            'label' => 'Terminado hace 3 días, sin renovar',
            'title' => 'Terminado hace 3 días, sin renovar: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'reminder_pause_ends' => [
            'label' => 'Vuelta de la pausa en 3 días',
            'title' => 'Vuelta de la pausa en 3 días: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'reminder_pass_low' => [
            'label' => 'Bono casi agotado',
            'title' => 'Bono casi agotado: :count cliente(s)',
            'body' => ':clients. Véalo en Seguimiento.',
        ],
        'days_gifted' => [
            'label' => 'Días regalados por el gerente',
            'title' => 'Días regalados: :client',
            'body' => ':days d en :offer · :reason · por :by.',
        ],
        'gift_requested' => [
            'label' => 'Días regalados pedidos a la dirección',
            'title' => 'Días regalados por decidir: :client',
            'body' => ':days d en :offer · :reason · pedido por :by. Regalar o rechazar en su ficha.',
        ],
        'gift_accepted' => [
            'label' => 'Días regalados concedidos por la dirección',
            'title' => 'Días regalados concedidos: :client',
            'body' => 'La dirección regala :days d en :offer. Puede avisar al cliente.',
        ],
        'gift_refused' => [
            'label' => 'Días regalados rechazados por la dirección',
            'title' => 'Días regalados rechazados: :client',
            'body' => 'La dirección no concede los :days d pedidos en :offer. Su nota está en el historial del cliente.',
        ],
        'access_blocked' => [
            'label' => 'Acceso bloqueado por el gerente',
            'title' => 'Acceso bloqueado: :client',
            'body' => ':reason · por :by. El escaneo rechaza la entrada hasta el desbloqueo.',
        ],
        'blocked_at_desk' => [
            'label' => 'Cliente bloqueado en recepción',
            'title' => 'En recepción: :client (acceso bloqueado)',
            'body' => ':reason. :by le espera en recepción. Desbloquee desde su ficha si está resuelto.',
        ],
        'branch_closed' => [
            'label' => 'Cierre excepcional',
            'title' => 'Gimnasio cerrado :dates',
            'body' => ':reason · registrado por :by. :effect',
        ],
        'weekly_report' => [
            'label' => 'Balance del lunes',
            'title' => 'Balance de la semana · :branch',
            'body' => 'Semana :week: :summary',
        ],
        'transferred' => [
            'label' => 'Abono transferido',
            'title' => 'Abono transferido: :client',
            'body' => ':offer · :what · :origin · :reason · por :by.',
        ],
    ],
];
