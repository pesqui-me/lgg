<?php

declare(strict_types=1);

return [
    'module' => 'Treasury',
    'finance' => [
        'cash_held' => [
            'label' => 'Money held in hand too long',
            'title' => ':holder is holding :amount',
            'body' => 'Part of it has been held for :days days. Remember to deposit it in the safe, the bank or Mobile Money.',
        ],
        'approval_asked' => [
            'label' => 'Expense to approve (management)',
            'title' => ':by: :what, :amount',
            'body' => 'It is waiting for your answer in Treasury › Expenses.',
        ],
        'approval_asked_manager' => [
            'label' => 'Expense to approve (manager)',
            'title' => ':by: :what, :amount',
            'body' => 'It is waiting for your answer in Treasury › Expenses.',
        ],
        'approval_granted' => [
            'label' => 'Expense approved',
            'title' => ':what: approved',
            'body' => ':by approved :amount. An approved request is paid from Treasury › Expenses.',
        ],
        'approval_refused' => [
            'label' => 'Expense refused',
            'title' => ':what: refused',
            'body' => ':by refused :amount. The reason is in Treasury › Expenses.',
        ],
        'bill_due' => [
            'label' => 'Recurring expense to pay',
            'title' => 'Due :due: :what',
            'body' => ':amount. Pay it from Treasury › To pay.',
        ],
        'budget_reached' => [
            'label' => 'Budget almost reached',
            'title' => ':what: :pct % of the budget',
            'body' => ':spent spent of :budget. Nothing is blocked: see Treasury › Budgets.',
        ],
        'budget_over' => [
            'label' => 'Budget exceeded',
            'title' => ':what: budget exceeded',
            'body' => ':spent spent of :budget. Nothing is blocked: see Treasury › Budgets.',
        ],
    ],
];
