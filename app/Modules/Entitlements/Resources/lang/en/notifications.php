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
    ],
];
