<?php

declare(strict_types=1);

return [
    'roles' => [
        'owner' => 'Owner',
        'director' => 'Management',
        'manager' => 'Manager',
        'cashier' => 'Cashier',
        'reception' => 'Reception',
        'coach' => 'Coach',
    ],
    'errors' => [
        'email_taken' => 'The address ":email" is already used by another account.',
        'branch_required' => 'Choose the branch for this role.',
        'organization_role_has_no_branch' => 'This role covers the whole organisation: do not choose a branch.',
        'unknown_branch' => 'This branch does not exist or has been archived.',
        'not_allowed' => 'You are not allowed to make this change.',
        'last_owner' => 'At least one active owner must remain.',
        'self' => 'You cannot suspend your own account.',
    ],
    'command' => [
        'account' => 'My account',
        'account_keywords' => 'profile, station code, code, password, account',
    ],
];
