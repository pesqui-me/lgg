<?php

declare(strict_types=1);

return [
    'nav' => [
        'home' => 'Inicio',
        'settings' => 'Ajustes',
    ],
    'menu' => [
        'open' => 'Abrir el menú',
        'close' => 'Cerrar el menú',
    ],
    'header' => [
        'all_branches' => 'Todas las sucursales',
        'datetime' => 'dddd, D [de] MMMM · H:mm',
    ],
    'user' => [
        'logout' => 'Cerrar sesión',
    ],
    'settings' => [
        'title' => 'Ajustes',
        'intro' => 'Ajustes de la empresa. Cada persona solo ve lo que puede cambiar; el resto del equipo no tiene acceso.',
    ],
    'home' => [
        'all_branches' => 'Todas las sucursales',
        'morning' => 'Buenos días :name',
        'evening' => 'Buenas tardes :name',
        'new_sale' => 'Nueva venta',
        'new_client' => 'Nuevo cliente',
        'search_label' => 'Buscar un cliente',
        'search_placeholder' => 'Buscar un cliente: nombre, teléfono o código',
        'search_submit' => 'Buscar',
        'todo' => [
            'title' => 'Por hacer hoy',
            'none' => 'Nada pendiente: todo está al día.',
        ],
        'day' => [
            'title' => 'El día en :branch',
            'subtitle' => 'Comparado con un :weekday habitual, a la misma hora',
            'no_history' => 'Hoy. La comparación llegará tras unas semanas de actividad.',
            'usual' => 'habitual :value',
            'now' => 'hoy',
        ],
        'point' => [
            'title' => 'Resumen del día',
            'subtitle' => 'Listo para pegar en WhatsApp.',
            'heading' => 'Resumen del día · :branch',
            'when' => ':date, :time',
            'todo' => 'Por hacer:',
            'usual' => 'habitual: :value',
            'line' => ':label: :value',
            'copy' => 'Copiar',
            'copied' => 'Copiado',
            'share' => 'WhatsApp',
        ],
        'branches' => [
            'title' => 'Sus clubes',
            'period' => 'Periodo',
            'all' => 'Todas las sucursales',
            'periods' => ['jour' => 'Hoy', 'semaine' => 'Semana', 'mois' => 'Mes'],
            'versus' => ['jour' => 'Comparado con un mismo día habitual, a la misma hora.', 'semaine' => 'Comparado con la semana pasada, en el mismo momento.', 'mois' => 'Comparado con el mes pasado, en el mismo momento.'],
            'todos' => '{1} :count por hacer|[2,*] :count por hacer',
            'open' => 'Ver :branch',
        ],
    ],
    'command' => [
        'label' => 'Barra de comandos',
        'open' => 'Abrir la barra de comandos',
        'placeholder' => 'Buscar un cliente, una venta, una acción…',
        'input_label' => 'Buscar',
        'actions' => 'Acciones',
        'go_to' => 'Ir a',
        'empty' => 'No se encontró nada para «:term».',
        'count' => '{0} Sin resultados|{1} :count resultado|[2,*] :count resultados',
        'close' => 'Cerrar',
        'enter_to_open' => 'Intro para abrir',
        'hint_choose' => 'elegir',
        'hint_open' => 'abrir',
        'hint_close' => 'cerrar',
        'keys' => [
            'shift' => 'Mayús',
            'enter' => 'Intro',
            'esc' => 'Esc',
        ],
        'help' => [
            'title' => 'Atajos de teclado',
            'button' => 'Atajos',
            'open_bar' => 'Abrir la barra de comandos',
            'show_help' => 'Mostrar atajos',
            'choose' => 'Elegir una línea',
            'open_line' => 'Abrir la línea elegida',
            'close' => 'Cerrar la barra o la ayuda',
        ],
    ],
];
