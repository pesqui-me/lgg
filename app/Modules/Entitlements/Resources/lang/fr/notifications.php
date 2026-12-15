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
        'reminder_ends_soon' => [
            'label' => 'Fin d\'abonnement dans 7 jours',
            'title' => 'Fin d\'abonnement dans 7 jours : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'reminder_ends_tomorrow' => [
            'label' => 'Fin d\'abonnement demain',
            'title' => 'Fin d\'abonnement demain : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'reminder_ended' => [
            'label' => 'Fini depuis 3 jours, pas renouvelé',
            'title' => 'Fini depuis 3 jours, pas renouvelé : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'reminder_pause_ends' => [
            'label' => 'Retour de pause dans 3 jours',
            'title' => 'Retour de pause dans 3 jours : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'reminder_pass_low' => [
            'label' => 'Carnet presque fini',
            'title' => 'Carnet presque fini : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
    ],
];
