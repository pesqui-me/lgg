<?php

declare(strict_types=1);

return [
    'module' => 'Trésorerie',
    'finance' => [
        'cash_held' => [
            'label' => 'Argent gardé en main trop longtemps',
            'title' => ':holder garde :amount',
            'body' => 'Une partie est gardée depuis :days jours. Pensez à la déposer au coffre, à la banque ou en Mobile Money.',
        ],
        'approval_asked' => [
            'label' => 'Dépense à accorder (direction)',
            'title' => ':by : :what, :amount',
            'body' => 'Elle attend votre réponse dans Trésorerie › Dépenses.',
        ],
        'approval_asked_manager' => [
            'label' => 'Dépense à valider (gérant)',
            'title' => ':by : :what, :amount',
            'body' => 'Elle attend votre réponse dans Trésorerie › Dépenses.',
        ],
        'approval_granted' => [
            'label' => 'Dépense accordée',
            'title' => ':what : accordée',
            'body' => ':by a accordé :amount. Une demande accordée se paie depuis Trésorerie › Dépenses.',
        ],
        'approval_refused' => [
            'label' => 'Dépense refusée',
            'title' => ':what : refusée',
            'body' => ':by a refusé :amount. Le motif est dans Trésorerie › Dépenses.',
        ],
        'bill_due' => [
            'label' => 'Dépense qui revient à payer',
            'title' => 'À payer le :due : :what',
            'body' => ':amount. À payer depuis Trésorerie › À payer.',
        ],
        'budget_reached' => [
            'label' => 'Budget presque atteint',
            'title' => ':what : :pct % du budget',
            'body' => ':spent dépensés sur :budget. Rien n\'est bloqué : voir Trésorerie › Budgets.',
        ],
        'budget_over' => [
            'label' => 'Budget dépassé',
            'title' => ':what : budget dépassé',
            'body' => ':spent dépensés sur :budget. Rien n\'est bloqué : voir Trésorerie › Budgets.',
        ],
    ],
];
