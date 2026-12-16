<?php

declare(strict_types=1);

return [
    'module' => 'Tesorería',
    'finance' => [
        'cash_held' => [
            'label' => 'Dinero en mano demasiado tiempo',
            'title' => ':holder guarda :amount',
            'body' => 'Una parte se guarda desde hace :days días. Recuerde depositarla en la caja fuerte, el banco o Mobile Money.',
        ],
        'approval_asked' => [
            'label' => 'Gasto por aprobar (dirección)',
            'title' => ':by: :what, :amount',
            'body' => 'Espera su respuesta en Tesorería › Gastos.',
        ],
        'approval_asked_manager' => [
            'label' => 'Gasto por validar (gerente)',
            'title' => ':by: :what, :amount',
            'body' => 'Espera su respuesta en Tesorería › Gastos.',
        ],
        'approval_granted' => [
            'label' => 'Gasto aprobado',
            'title' => ':what: aprobado',
            'body' => ':by aprobó :amount. Una solicitud aprobada se paga desde Tesorería › Gastos.',
        ],
        'approval_refused' => [
            'label' => 'Gasto rechazado',
            'title' => ':what: rechazado',
            'body' => ':by rechazó :amount. El motivo está en Tesorería › Gastos.',
        ],
        'bill_due' => [
            'label' => 'Gasto que vuelve por pagar',
            'title' => 'Vence el :due: :what',
            'body' => ':amount. Se paga desde Tesorería › Por pagar.',
        ],
        'budget_reached' => [
            'label' => 'Presupuesto casi alcanzado',
            'title' => ':what: :pct % del presupuesto',
            'body' => ':spent gastados de :budget. Nada se bloquea: ver Tesorería › Presupuestos.',
        ],
        'budget_over' => [
            'label' => 'Presupuesto superado',
            'title' => ':what: presupuesto superado',
            'body' => ':spent gastados de :budget. Nada se bloquea: ver Tesorería › Presupuestos.',
        ],
    ],
];
