<?php

declare(strict_types=1);

return [
    'module' => 'Memberships',
    'entitlements' => [
        'pause_requested' => [
            'label' => 'Pause requested from the phone',
            'title' => 'Pause requested: :client',
            'body' => ':offer, :days days from :from: accept or decline on their profile.',
        ],
        'reminder_ends_soon' => [
            'label' => 'Membership ends in 7 days',
            'title' => 'Membership ends in 7 days: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'reminder_ends_tomorrow' => [
            'label' => 'Membership ends tomorrow',
            'title' => 'Membership ends tomorrow: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'reminder_ended' => [
            'label' => 'Ended 3 days ago, not renewed',
            'title' => 'Ended 3 days ago, not renewed: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'reminder_pause_ends' => [
            'label' => 'Back from pause in 3 days',
            'title' => 'Back from pause in 3 days: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'reminder_pass_low' => [
            'label' => 'Pass almost used',
            'title' => 'Pass almost used: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
    ],
];
