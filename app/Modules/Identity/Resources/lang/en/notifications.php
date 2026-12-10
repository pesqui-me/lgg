<?php

declare(strict_types=1);

return [
    'module' => 'Staff',
    'identity' => [
        'staff_invited' => [
            'label' => 'Welcome message when my account is created',
            'title' => 'Welcome to the team',
            'body' => 'Hello :name, an account has been created for you. Your notifications will appear here.',
        ],
        'staff_role_assigned' => [
            'label' => 'Change to my role',
            'title' => 'Your role has changed',
            'body' => 'Hello :name, your role has been updated. Sign in again to see your new access.',
        ],
        'staff_suspended' => [
            'label' => 'Staff account suspended',
            'title' => 'Staff account suspended',
            'body' => 'A staff account has just been suspended.',
        ],
    ],
];
