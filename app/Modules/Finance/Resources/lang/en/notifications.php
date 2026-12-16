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
    ],
];
