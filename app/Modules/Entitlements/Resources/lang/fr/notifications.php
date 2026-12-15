<?php

declare(strict_types=1);

return [
    'module' => 'Abonnements',
    'entitlements' => [
        'pause_requested' => [
            'label' => 'Pause demandée depuis le téléphone',
            'title' => 'Pause demandée : :client',
            'body' => ':offer, :days jours à partir du :from : à accepter ou refuser sur sa fiche.',
        ],
    ],
];
