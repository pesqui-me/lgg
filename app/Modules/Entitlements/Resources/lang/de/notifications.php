<?php

declare(strict_types=1);

return [
    'module' => 'Mitgliedschaften',
    'entitlements' => [
        'pause_requested' => [
            'label' => 'Pause vom Handy angefragt',
            'title' => 'Pause angefragt: :client',
            'body' => ':offer, :days Tage ab :from: in der Kundenakte annehmen oder ablehnen.',
        ],
    ],
];
