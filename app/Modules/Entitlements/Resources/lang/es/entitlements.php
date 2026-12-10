<?php

declare(strict_types=1);

return [
    'panel' => [
        'title' => 'Derechos de acceso',
        'none' => 'Este cliente no tiene derechos de acceso.',
        'all_branches' => 'Todas las sedes',
        'period' => 'del :from al :to',
        'from' => 'desde el :from',
        'sessions' => '{1} :count sesión|[2,*] :count sesiones',
        'paused_days' => '{1} :count día de pausa|[2,*] :count días de pausa',
        'pause_period' => 'En pausa del :from al :to',
        'cancelled' => 'Anulado: :reason',
    ],
    'status' => [
        'scheduled' => 'Próximo',
        'active' => 'Activo',
        'paused' => 'En pausa',
        'expired' => 'Caducado',
        'cancelled' => 'Anulado',
    ],
    'actions' => [
        'pause' => 'Pausar',
        'resume' => 'Reanudar ahora',
        'cancel' => 'Anular el derecho',
        'confirm_pause' => 'Confirmar la pausa',
        'confirm_cancel' => 'Confirmar la anulación',
        'close' => 'Cerrar',
    ],
    'pause' => [
        'start' => 'Inicio de la pausa',
        'days' => 'Número de días',
        'left' => '{0} No quedan días de pausa|{1} Queda :count día|[2,*] Quedan :count días',
        'reason' => 'Motivo (opcional)',
    ],
    'cancel' => [
        'reason' => 'Motivo de la anulación',
        'hint' => 'Obligatorio. Queda en el historial del cliente.',
    ],
    'grant' => [
        'branch' => 'Sede',
        'offer' => 'Oferta',
        'starts_on' => 'Inicio',
        'action' => 'Añadir el derecho',
        'hint' => 'Una fecha de inicio futura crea una preventa: el derecho se activará ese día. El cobro se hará con el módulo Ventas.',
    ],
    'errors' => [
        'unknown_client' => 'Este cliente no existe.',
        'offer_not_sold' => 'Esta oferta no se vende en esta sede.',
        'pause_not_allowed' => 'Este derecho no se puede pausar.',
        'pause_in_past' => 'Una pausa no puede empezar en el pasado.',
        'pause_too_short' => 'Una pausa dura al menos :min días.',
        'pause_quota' => 'Quedan :left días de pausa para este derecho.',
        'pause_overlap' => 'Esta pausa se solapa con otra.',
        'no_pause' => 'No hay pausa en curso ni próxima.',
        'already_cancelled' => 'Este derecho ya está anulado.',
        'reason_required' => 'Indique un motivo de al menos 5 caracteres.',
    ],
];
