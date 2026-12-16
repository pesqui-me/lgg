<?php

declare(strict_types=1);

return [
    'module' => 'Finanzen',
    'finance' => [
        'cash_held' => [
            'label' => 'Bargeld zu lange in der Hand',
            'title' => ':holder verwahrt :amount',
            'body' => 'Ein Teil wird seit :days Tagen verwahrt. Bitte in den Tresor, auf die Bank oder per Mobile Money einzahlen.',
        ],
        'approval_asked' => [
            'label' => 'Ausgabe freizugeben (Geschäftsleitung)',
            'title' => ':by: :what, :amount',
            'body' => 'Sie wartet auf Ihre Antwort unter Finanzen › Ausgaben.',
        ],
        'approval_asked_manager' => [
            'label' => 'Ausgabe freizugeben (Studioleitung)',
            'title' => ':by: :what, :amount',
            'body' => 'Sie wartet auf Ihre Antwort unter Finanzen › Ausgaben.',
        ],
        'approval_granted' => [
            'label' => 'Ausgabe freigegeben',
            'title' => ':what: freigegeben',
            'body' => ':by hat :amount freigegeben. Eine freigegebene Anfrage wird unter Finanzen › Ausgaben bezahlt.',
        ],
        'approval_refused' => [
            'label' => 'Ausgabe abgelehnt',
            'title' => ':what: abgelehnt',
            'body' => ':by hat :amount abgelehnt. Der Grund steht unter Finanzen › Ausgaben.',
        ],
        'bill_due' => [
            'label' => 'Wiederkehrende Ausgabe fällig',
            'title' => 'Fällig am :due: :what',
            'body' => ':amount. Zu zahlen unter Finanzen › Zu zahlen.',
        ],
        'budget_reached' => [
            'label' => 'Budget fast erreicht',
            'title' => ':what: :pct % des Budgets',
            'body' => ':spent von :budget ausgegeben. Nichts wird blockiert: siehe Finanzen › Budgets.',
        ],
        'budget_over' => [
            'label' => 'Budget überschritten',
            'title' => ':what: Budget überschritten',
            'body' => ':spent von :budget ausgegeben. Nichts wird blockiert: siehe Finanzen › Budgets.',
        ],
    ],
];
